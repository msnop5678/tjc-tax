/**
 * Thai personal income tax engine (ภ.ง.ด.90/91)
 * Pure functions: no DOM. Runs in the browser and in Node (for tests).
 *
 * rules = {
 *   year, brackets: [{min, max|null, rate}],
 *   expenses:   { '40(1-2)': {pct, max, label}, ... },
 *   deductions: { code: {label, max_amount, max_pct, pct_base, per_unit, max_units, group, sort} },
 *   groups:     { code: {label, max_amount, max_pct} }
 * }
 * input = {
 *   income: { '40(1)': n, '40(2)': n, '40(3)': n, '40(5)': n, '40(6)': n, '40(6)x': n, '40(7)': n, '40(8)': n },
 *   withheld: n,
 *   ded: { code: amount | count | 0/1 }
 * }
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.TaxEngine = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var round2 = function (x) { return Math.round(x * 100) / 100; };
  var num = function (x) { x = Number(x); return isFinite(x) && x > 0 ? x : 0; };

  // income key -> expense rule key (40(1) and 40(2) share one 100,000 cap)
  var EXPENSE_KEY = {
    '40(1)': '40(1-2)', '40(2)': '40(1-2)', '40(3)': '40(3)', '40(5)': '40(5)',
    '40(6)': '40(6)', '40(6)x': '40(6)x', '40(7)': '40(7)', '40(8)': '40(8)'
  };
  var PERSON_CODES = { spouse: 1 };          // checkbox-style: value 1 = claim
  var DONATION_GROUP = 'donation';
  // เงินได้ที่ได้รับยกเว้น (ผู้มีอายุ 65 ปีขึ้นไป / ผู้พิการ): ติ๊ก = 1 → หักออกจากเงินได้ก่อนหักค่าใช้จ่าย
  // ไม่ใช่ค่าลดหย่อน จึงไม่อยู่ในรายการลดหย่อน
  var EXEMPT_CODE = 'senior_exempt';
  var EXEMPT_ORDER = ['40(1)', '40(2)', '40(3)', '40(5)', '40(6)', '40(6)x', '40(7)', '40(8)'];

  function applyExemption(income, amount) {
    var out = {}, left = amount;
    Object.keys(income).forEach(function (k) { out[k] = num(income[k]); });
    EXEMPT_ORDER.forEach(function (k) {
      if (left <= 0 || !out[k]) return;
      var cut = Math.min(out[k], left);
      out[k] -= cut;
      left -= cut;
    });
    return { income: out, used: amount - left };
  }

  function progressiveTax(net, brackets) {
    var tax = 0, lines = [];
    brackets.forEach(function (b) {
      var top = b.max == null ? Infinity : b.max;
      if (net <= b.min) { lines.push({ min: b.min, max: b.max, rate: b.rate, taxable: 0, tax: 0 }); return; }
      var taxable = Math.min(net, top) - b.min;
      var t = taxable * b.rate / 100;
      tax += t;
      lines.push({ min: b.min, max: b.max, rate: b.rate, taxable: taxable, tax: round2(t) });
    });
    return { tax: round2(tax), lines: lines };
  }

  function marginalRate(net, brackets) {
    var rate = 0;
    brackets.forEach(function (b) { if (net > b.min) rate = b.rate; });
    return rate;
  }

  function calcExpenses(income, rules) {
    var pooled = {};
    Object.keys(income).forEach(function (k) {
      var key = EXPENSE_KEY[k];
      if (!key) return;
      pooled[key] = (pooled[key] || 0) + num(income[k]);
    });
    var lines = [], total = 0;
    Object.keys(pooled).forEach(function (key) {
      var r = rules.expenses[key];
      if (!r || pooled[key] <= 0) return;
      var amt = pooled[key] * r.pct / 100;
      if (r.max != null) amt = Math.min(amt, r.max);
      amt = round2(amt);
      total += amt;
      lines.push({ code: key, label: r.label, income: pooled[key], amount: amt });
    });
    return { total: round2(total), lines: lines };
  }

  // Cap of a single deduction item, before group caps.
  function itemCap(code, r, ctx) {
    var cap = r.max_amount == null ? Infinity : r.max_amount;
    if (r.max_pct != null) {
      var base = r.pct_base === 'salary' ? ctx.salary : ctx.totalIncome;
      cap = Math.min(cap, base * r.max_pct / 100);
    }
    return cap;
  }

  function calculate(rules, input) {
    input = input || {};
    var ded = input.ded || {};
    var gross = input.income || {};

    var grossIncome = 0;
    Object.keys(EXPENSE_KEY).forEach(function (k) { grossIncome += num(gross[k]); });

    // เงินได้ที่ได้รับยกเว้น: หักก่อน แล้วคำนวณทุกอย่างจากเงินได้ที่เหลือ
    var exemptRule = rules.deductions[EXEMPT_CODE];
    var exempt = { income: gross, used: 0 };
    if (exemptRule && num(ded[EXEMPT_CODE]) >= 1) exempt = applyExemption(gross, exemptRule.max_amount || 0);
    var income = exempt.income;

    var totalIncome = 0;   // เงินได้ที่ต้องเสียภาษี (หลังหักส่วนที่ได้รับยกเว้น)
    Object.keys(EXPENSE_KEY).forEach(function (k) { totalIncome += num(income[k]); });
    var salary = num(income['40(1)']);
    var ctx = { totalIncome: totalIncome, salary: salary };

    var expenses = calcExpenses(income, rules);

    // ---- 1) deductions except donations ----
    var codes = Object.keys(rules.deductions).sort(function (a, b) {
      return rules.deductions[a].sort - rules.deductions[b].sort;
    });
    var lines = [];
    codes.forEach(function (code) {
      var r = rules.deductions[code];
      if (r.group === DONATION_GROUP || code === EXEMPT_CODE) return;
      var raw = num(ded[code]), claimed = 0, shown = raw;
      if (code === 'personal') { claimed = r.max_amount; shown = 1; }
      else if (PERSON_CODES[code]) { claimed = raw >= 1 ? r.max_amount : 0; }
      else if (r.per_unit) {
        var units = Math.floor(raw);
        if (r.max_units != null) units = Math.min(units, r.max_units);
        claimed = units * r.max_amount;
      } else {
        claimed = Math.min(raw, itemCap(code, r, ctx));
      }
      if (totalIncome <= 0) claimed = 0;
      lines.push({ code: code, label: r.label, group: r.group, input: shown, claimed: round2(claimed),
        capped: !r.per_unit && !PERSON_CODES[code] && code !== 'personal' && claimed < raw });
    });

    // ---- 2) group caps (retirement 500k, life+health 100k) ----
    // Trim from the last item in sort order so earlier items keep their full amount.
    Object.keys(rules.groups).forEach(function (g) {
      if (g === DONATION_GROUP) return;
      var cap = rules.groups[g].max_amount;
      if (cap == null) return;
      var members = lines.filter(function (l) { return l.group === g; });
      var sum = members.reduce(function (s, l) { return s + l.claimed; }, 0);
      for (var i = members.length - 1; i >= 0 && sum > cap; i--) {
        var cut = Math.min(members[i].claimed, sum - cap);
        members[i].claimed = round2(members[i].claimed - cut);
        members[i].capped = true;
        sum -= cut;
      }
    });

    var dedTotal = lines.reduce(function (s, l) { return s + l.claimed; }, 0);

    // ---- 3) donations: capped at % of income after expenses & deductions ----
    var donationCap = rules.groups[DONATION_GROUP] ? rules.groups[DONATION_GROUP].max_pct : 10;
    var baseForDonation = Math.max(0, totalIncome - expenses.total - dedTotal);
    var donationTotal = 0;
    if (rules.deductions.donation_edu) {
      var edu = num(ded.donation_edu);
      var eduClaim = Math.min(edu * 2, baseForDonation * donationCap / 100);
      lines.push({ code: 'donation_edu', label: rules.deductions.donation_edu.label, group: DONATION_GROUP,
        input: edu, claimed: round2(eduClaim), capped: eduClaim < edu * 2 });
      donationTotal += eduClaim;
      baseForDonation -= eduClaim;
    }
    if (rules.deductions.donation_general) {
      var gen = num(ded.donation_general);
      var genClaim = Math.min(gen, baseForDonation * donationCap / 100);
      lines.push({ code: 'donation_general', label: rules.deductions.donation_general.label, group: DONATION_GROUP,
        input: gen, claimed: round2(genClaim), capped: genClaim < gen });
      donationTotal += genClaim;
    }
    dedTotal = round2(dedTotal + donationTotal);

    // ---- 4) tax ----
    var netIncome = round2(Math.max(0, totalIncome - expenses.total - dedTotal));
    var prog = progressiveTax(netIncome, rules.brackets);

    // วิธีที่ 2: เงินได้อื่นนอกจาก 40(1) ตั้งแต่ 120,000 บาท -> 0.5% ของเงินได้นั้น (ถ้าไม่เกิน 5,000 ได้รับยกเว้น)
    var nonSalary = totalIncome - salary;
    var flatTax = 0;
    if (nonSalary >= 120000) {
      flatTax = round2(nonSalary * 0.005);
      if (flatTax <= 5000) flatTax = 0;
    }
    var tax = Math.max(prog.tax, flatTax);
    var method = flatTax > prog.tax ? 'flat' : 'progressive';
    var withheld = num(input.withheld);

    return {
      year: rules.year,
      totalIncome: round2(grossIncome),      // เงินได้ทั้งปี (ก่อนหักส่วนที่ได้รับยกเว้น)
      exempt: round2(exempt.used),           // เงินได้ที่ได้รับยกเว้น
      taxableIncome: round2(totalIncome),    // เงินได้หลังหักส่วนที่ได้รับยกเว้น
      taxableSalary: round2(salary),
      expenses: expenses,
      deductions: { total: dedTotal, lines: lines },
      netIncome: netIncome,
      taxProgressive: prog.tax,
      taxFlat: flatTax,
      bracketLines: prog.lines,
      tax: round2(tax),
      method: method,
      effectiveRate: grossIncome > 0 ? round2(tax / grossIncome * 100) : 0,
      marginalRate: marginalRate(netIncome, rules.brackets),
      withheld: withheld,
      balance: round2(tax - withheld)   // > 0 ต้องชำระเพิ่ม, < 0 ได้คืน
    };
  }

  /**
   * Tax planning: for each plannable deduction, how much more can be claimed
   * (respecting item and group caps) and how much tax that saves.
   */
  var PLANNABLE = ['ssf', 'rmf', 'thai_esg', 'pension_ins', 'life_ins', 'health_ins', 'nsf'];

  function plan(rules, input) {
    var base = calculate(rules, input);
    if (base.taxableIncome <= 0) return { base: base, suggestions: [] };
    var ctx = { totalIncome: base.taxableIncome, salary: base.taxableSalary };
    var byCode = {};
    base.deductions.lines.forEach(function (l) { byCode[l.code] = l; });

    var suggestions = [];
    PLANNABLE.forEach(function (code) {
      var r = rules.deductions[code];
      if (!r || !byCode[code]) return;
      var claimed = byCode[code].claimed;
      var room = itemCap(code, r, ctx) - claimed;
      if (r.group && rules.groups[r.group] && rules.groups[r.group].max_amount != null) {
        var used = base.deductions.lines
          .filter(function (l) { return l.group === r.group; })
          .reduce(function (s, l) { return s + l.claimed; }, 0);
        room = Math.min(room, rules.groups[r.group].max_amount - used);
      }
      room = Math.floor(Math.max(0, room));
      if (room <= 0) return;

      var next = JSON.parse(JSON.stringify(input));
      next.ded = next.ded || {};
      next.ded[code] = claimed + room;
      var after = calculate(rules, next);
      var saving = round2(base.tax - after.tax);
      if (saving <= 0) return;
      suggestions.push({ code: code, label: r.label, room: room, saving: saving, taxAfter: after.tax });
    });
    suggestions.sort(function (a, b) { return b.saving - a.saving; });
    return { base: base, suggestions: suggestions };
  }

  return { calculate: calculate, plan: plan, progressiveTax: progressiveTax };
});
