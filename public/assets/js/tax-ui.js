(function () {
  'use strict';
  var rules = window.TAX_RULES;
  var form = document.getElementById('tax-form');
  if (!rules || !form) return;

  var STORAGE_KEY = 'acct_tax_calc_' + rules.year;
  var $ = function (id) { return document.getElementById(id); };
  var fmt = function (n, d) {
    d = d == null ? 2 : d;
    return Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: d, maximumFractionDigits: d });
  };
  var parseMoney = function (s) {
    var n = parseFloat(String(s || '').replace(/[^0-9.]/g, ''));
    return isFinite(n) && n > 0 ? n : 0;
  };

  // ---------- read form ----------
  function readInput() {
    var salaryYear = parseMoney($('salary_monthly').value) * 12 + parseMoney($('bonus').value);
    $('salary_year').textContent = fmt(salaryYear, 0);

    var income = { '40(1)': salaryYear };
    form.querySelectorAll('[data-income]').forEach(function (el) {
      income[el.dataset.income] = parseMoney(el.value);
    });

    var ded = {};
    form.querySelectorAll('[data-ded]').forEach(function (el) {
      if (el.type === 'checkbox') ded[el.dataset.ded] = el.checked ? 1 : 0;
      else if (el.type === 'number') ded[el.dataset.ded] = Math.max(0, parseInt(el.value, 10) || 0);
      else ded[el.dataset.ded] = parseMoney(el.value);
    });

    return { income: income, withheld: parseMoney($('withheld').value), ded: ded };
  }

  // ---------- animation ----------
  var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  // ตัวเลขผลลัพธ์นับขึ้น/ลงจากค่าเดิมไปค่าใหม่
  function tween(el, to) {
    var from = el._v == null ? 0 : el._v;
    el._v = to;
    cancelAnimationFrame(el._raf);
    if (calm || Math.abs(to - from) < 0.005) { el.textContent = fmt(to); return; }
    var t0 = performance.now(), dur = Math.min(900, 350 + Math.abs(to - from) / 200);
    (function step(now) {
      var k = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - k, 3);
      el.textContent = fmt(from + (to - from) * e);
      if (k < 1) el._raf = requestAnimationFrame(step);
    })(t0);
  }
  // ใส่ข้อความ แล้วกะพริบสีทองถ้าค่าเปลี่ยน
  function setText(el, text) {
    if (el.textContent === text) return;
    el.textContent = text;
    if (calm) return;
    el.classList.remove('tc-flash'); void el.offsetWidth; el.classList.add('tc-flash');
  }
  function replay(el, cls) {
    if (calm) return;
    el.classList.remove(cls); void el.offsetWidth; el.classList.add(cls);
  }

  // ---------- render ----------
  function row(cells) {
    var tr = document.createElement('tr');
    cells.forEach(function (c) {
      var td = document.createElement('td');
      if (c && c.className) { td.className = c.className; td.textContent = c.text; }
      else td.textContent = c;
      tr.appendChild(td);
    });
    return tr;
  }

  function render(input) {
    var p = TaxEngine.plan(rules, input);
    var r = p.base;

    var main = $('result-main');
    var prevState = main.dataset.state || '';
    main.classList.remove('is-pay', 'is-refund', 'is-zero');
    if (r.totalIncome <= 0) {
      $('result-label').textContent = 'ภาษีที่ต้องชำระ';
      tween($('result-amount'), 0);
      $('result-sub').textContent = 'กรอกรายได้เพื่อเริ่มคำนวณ';
      main.classList.add('is-zero');
    } else if (r.balance > 0) {
      $('result-label').textContent = r.withheld > 0 ? 'ต้องชำระภาษีเพิ่ม' : 'ภาษีที่ต้องชำระ';
      tween($('result-amount'), r.balance);
      $('result-sub').textContent = 'บาท · ภาษีทั้งปี ' + fmt(r.tax) + ' บาท';
      main.classList.add('is-pay');
    } else if (r.balance < 0) {
      $('result-label').textContent = 'ได้รับภาษีคืน';
      tween($('result-amount'), -r.balance);
      $('result-sub').textContent = 'บาท · ภาษีทั้งปี ' + fmt(r.tax) + ' บาท';
      main.classList.add('is-refund');
    } else {
      $('result-label').textContent = 'ไม่ต้องชำระภาษีเพิ่ม';
      tween($('result-amount'), 0);
      $('result-sub').textContent = r.tax > 0 ? 'ภาษีที่ถูกหักไว้พอดีกับภาษีทั้งปี' : 'เงินได้สุทธิยังไม่ถึงเกณฑ์เสียภาษี';
      main.classList.add('is-zero');
    }

    // สถานะเปลี่ยน (ต้องจ่าย ↔ ได้คืน) → การ์ดผลลัพธ์เด้ง
    var state = main.classList.contains('is-pay') ? 'pay' : main.classList.contains('is-refund') ? 'refund' : 'zero';
    main.dataset.state = state;
    if (prevState && prevState !== state) replay(main, 'tc-bump');

    // แถบสรุปติดล่างจอ (มือถือ)
    var dock = $('tax-dock');
    if (dock) {
      dock.dataset.state = state;
      $('dock-label').textContent = $('result-label').textContent;
      $('dock-amount').textContent = '฿' + fmt(Math.abs(r.totalIncome > 0 ? r.balance : 0));
      $('dock-sub').textContent = r.totalIncome > 0
        ? 'ขั้นสูงสุด ' + fmt(r.marginalRate, 0) + '% · ภาษีทั้งปี ' + fmt(r.tax)
        : 'กรอกรายได้เพื่อเริ่มคำนวณ';
    }

    setText($('r-income'), fmt(r.totalIncome));
    $('r-exempt-row').hidden = !(r.exempt > 0);
    setText($('r-exempt'), '− ' + fmt(r.exempt));
    setText($('r-expense'), '− ' + fmt(r.expenses.total));
    setText($('r-deduction'), '− ' + fmt(r.deductions.total));
    setText($('r-net'), fmt(r.netIncome));
    setText($('r-tax'), fmt(r.tax));
    setText($('r-withheld'), '− ' + fmt(r.withheld));
    setText($('r-rates'), fmt(r.effectiveRate) + '% / ' + fmt(r.marginalRate, 0) + '%');

    // แถบอัตราภาษีที่แท้จริง (เทียบกับอัตราสูงสุด 35%)
    var topRate = Math.max.apply(null, (rules.brackets || []).map(function (b) { return Number(b.rate) || 0; }).concat([35]));
    $('rate-fill').style.width = Math.min(100, r.effectiveRate / topRate * 100).toFixed(1) + '%';
    $('rate-cap').textContent = 'อัตราภาษีที่แท้จริง ' + fmt(r.effectiveRate) + '% · ขั้นสูงสุดที่โดน ' + fmt(r.marginalRate, 0) + '%';
    $('r-method').textContent = r.taxFlat > 0
      ? 'มีเงินได้นอกจากเงินเดือนตั้งแต่ 120,000 บาท จึงเทียบ 2 วิธี: ขั้นบันได ' + fmt(r.taxProgressive) +
        ' บาท / 0.5% ของเงินได้ ' + fmt(r.taxFlat) + ' บาท → ใช้วิธี' + (r.method === 'flat' ? ' 0.5%' : 'ขั้นบันได') + ' (เสียภาษีตามวิธีที่สูงกว่า)'
      : '';

    var dl = $('r-ded-lines');
    dl.innerHTML = '';
    r.deductions.lines.filter(function (l) { return l.claimed > 0 || l.capped; }).forEach(function (l) {
      dl.appendChild(row([l.label + (l.capped ? ' (เต็มเพดาน)' : ''), { className: 'num', text: fmt(l.claimed) }]));
    });
    r.expenses.lines.forEach(function (l) {
      dl.appendChild(row(['หักค่าใช้จ่าย: ' + l.label, { className: 'num', text: fmt(l.amount) }]));
    });

    var bt = $('r-brackets');
    bt.innerHTML = '';
    bt.appendChild(row(['ช่วงเงินได้สุทธิ', 'อัตรา', { className: 'num', text: 'ภาษี' }]));
    r.bracketLines.forEach(function (b) {
      var range = fmt(b.min + (b.min ? 1 : 0), 0) + ' – ' + (b.max == null ? 'ขึ้นไป' : fmt(b.max, 0));
      var tr = row([range, b.rate === 0 ? 'ยกเว้น' : b.rate + '%', { className: 'num', text: fmt(b.tax) }]);
      if (b.taxable > 0) tr.className = 'hit';
      bt.appendChild(tr);
    });

    var list = $('plan-list');
    var hadItems = list.querySelectorAll('.plan-item').length;
    list.innerHTML = '';
    // เล่นอนิเมชันรายการแนะนำเฉพาะตอนรายการเปลี่ยน ไม่ใช่ทุกครั้งที่พิมพ์
    list.classList.toggle('tc-still', hadItems > 0 && hadItems === (r.tax > 0 ? p.suggestions.length : -1));
    if (r.totalIncome <= 0) {
      list.innerHTML = '<p class="muted">กรอกรายได้ก่อน ระบบจะแนะนำให้</p>';
    } else if (r.tax <= 0) {
      list.innerHTML = '<p class="muted">ตอนนี้คุณไม่ต้องเสียภาษี จึงไม่จำเป็นต้องซื้อเพื่อลดหย่อนเพิ่ม</p>';
    } else if (!p.suggestions.length) {
      list.innerHTML = '<p class="muted">คุณใช้สิทธิ์ลดหย่อนหลักครบแล้ว</p>';
    } else {
      p.suggestions.forEach(function (s, i) {
        var div = document.createElement('div');
        div.className = 'plan-item';
        div.style.setProperty('--i', i);
        var pct = s.room > 0 ? (s.saving / s.room * 100) : 0;
        div.innerHTML =
          '<div class="plan-name"></div>' +
          '<div class="plan-figs"><span>ซื้อเพิ่มได้อีก <b class="room"></b> บาท</span>' +
          '<span class="save">ประหยัดภาษี <b class="saving"></b> บาท</span></div>' +
          '<div class="plan-note muted small"></div>';
        div.querySelector('.plan-name').textContent = s.label;
        div.querySelector('.room').textContent = fmt(s.room, 0);
        div.querySelector('.saving').textContent = fmt(s.saving);
        div.querySelector('.plan-note').textContent = 'ได้ภาษีคืนประมาณ ' + fmt(pct, 0) + '% ของเงินที่ซื้อ';
        list.appendChild(div);
      });
    }
  }

  // ---------- persistence (localStorage เท่านั้น) ----------
  function fields() { return form.querySelectorAll('input:not(#remember)'); }
  function keyOf(el) { return el.id || ('ded:' + (el.dataset.ded || '')) + ('inc:' + (el.dataset.income || '')); }

  function save() {
    if (!$('remember').checked) { localStorage.removeItem(STORAGE_KEY); return; }
    var data = {};
    fields().forEach(function (el) { data[keyOf(el)] = el.type === 'checkbox' ? el.checked : el.value; });
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(data)); } catch (e) { /* storage full / disabled */ }
  }
  function load() {
    var data;
    try { data = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null'); } catch (e) { data = null; }
    if (!data) return;
    fields().forEach(function (el) {
      var v = data[keyOf(el)];
      if (v == null) return;
      if (el.type === 'checkbox') el.checked = !!v; else el.value = v;
    });
    // เปิดกล่องรายได้อื่นถ้ามีค่า
    if (Array.prototype.some.call(form.querySelectorAll('[data-income]'), function (el) { return parseMoney(el.value) > 0; })) {
      $('more-income').open = true;
    }
    // เปิดหมวดค่าลดหย่อนที่มีค่ากรอกไว้ จะได้เห็นว่าใช้สิทธิอะไรอยู่
    form.querySelectorAll('details.ded-sec').forEach(function (d) {
      if (Array.prototype.some.call(d.querySelectorAll('[data-ded]'), function (el) {
        return el.type === 'checkbox' ? el.checked : parseMoney(el.value) > 0;
      })) d.open = true;
    });
  }

  // ---------- events ----------
  var timer;
  function update() {
    clearTimeout(timer);
    timer = setTimeout(function () { render(readInput()); save(); }, 120);
  }
  form.addEventListener('input', update);
  form.addEventListener('change', update);

  form.querySelectorAll('[data-money]').forEach(function (el) {
    el.addEventListener('blur', function () {
      var n = parseMoney(el.value);
      el.value = n ? fmt(n, n % 1 ? 2 : 0) : '';
    });
    el.addEventListener('focus', function () {
      var n = parseMoney(el.value);
      el.value = n ? String(n) : '';
      el.select();
    });
  });

  $('btn-reset').addEventListener('click', function () {
    fields().forEach(function (el) { if (el.type === 'checkbox') el.checked = false; else el.value = ''; });
    localStorage.removeItem(STORAGE_KEY);
    render(readInput());
  });

  load();
  render(readInput());

  // ซ่อนแถบสรุปล่างจอเมื่อการ์ดผลลัพธ์อยู่ในจอแล้ว
  if ($('tax-dock') && 'IntersectionObserver' in window) {
    new IntersectionObserver(function (es) {
      $('tax-dock').classList.toggle('is-off', es[0].isIntersecting);
    }).observe($('result-main'));
  }
})();
