(function () {
  'use strict';
  var money = function (n) { return '฿' + Math.round(Math.max(0, n || 0)).toLocaleString('th-TH'); };
  var signedMoney = function (n) { return (n < 0 ? '−' : '') + money(Math.abs(n)); };
  var parse = function (v) { return Math.max(0, Number(String(v == null ? '' : v).replace(/[^0-9.\-]/g, '')) || 0); };
  var n = function (form, key) { var el = form.elements[key]; return parse(el && el.value); };
  var filled = function (form, key) { var el = form.elements[key]; return !!(el && String(el.value).trim() !== ''); };
  var thaiDate = function (value) { if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))) return ''; var parts = value.split('-'); return parts[2] + '/' + parts[1] + '/' + (Number(parts[0]) + 543); };
  var taxPersonal = function (base) { var bands = [[150000,0],[150000,5],[200000,10],[250000,15],[250000,20],[1000000,25],[3000000,30],[Infinity,35]], tax = 0, left = base; bands.forEach(function (b) { var part = Math.min(left,b[0]); tax += part*b[1]/100; left -= part; }); return tax; };
  var taxSme = function (profit, type) { if (type === 'standard') return profit * .2; return Math.max(0, Math.min(profit - 300000, 2700000)) * .15 + Math.max(0, profit - 3000000) * .2; };
  function set(root, name, text) { var el = root.querySelector('[data-out="'+name+'"]'); if (!el) return; el.textContent = text; var row = el.closest && el.closest('[data-optional]'); if (row) row.hidden = !/[1-9]/.test(text); }
  function corporate(form) {
    var root = form.closest('.sme-tax-layout') || form.closest('.sme-tool');
    var salesServiceRevenue = n(form, 'salesServiceRevenue');
    var otherRevenue = n(form, 'otherRevenue');
    var totalRevenue = salesServiceRevenue + otherRevenue;
    var accountingProfit = totalRevenue - n(form, 'deductibleExpenses');
    var addBacks = n(form, 'incomeAddBack') + n(form, 'nonDeductibleExpenses') + n(form, 'depreciationAddBack') + n(form, 'interestAddBack');
    var additionalType = form.elements.additionalDeductionType.value;
    var additionalDeductionInput = n(form, 'additionalDeduction');
    var additionalDeductionCap = n(form, 'additionalDeductionCap');
    var additionalDeduction = additionalType === 'none' ? 0 : Math.min(additionalDeductionInput, additionalDeductionCap);
    var otherDeductions = additionalDeduction;
    // เงินบริจาคเพื่อการกุศล/สาธารณประโยชน์: หักได้ไม่เกิน 2%
    // ของกำไรสุทธิก่อนหักเงินบริจาค
    var preDonationProfit = accountingProfit + addBacks - otherDeductions;
    var donationInput = n(form, 'donationDeduction');
    var donationCap = Math.max(0, preDonationProfit * 0.02);
    var donationDeduction = Math.min(donationInput, donationCap);
    var additionalDeductions = otherDeductions + donationDeduction;
    var profit = preDonationProfit - donationDeduction;
    // ใช้ผลขาดทุนยกมาได้เฉพาะเมื่อปีนี้มีกำไร และไม่เกินกำไรของปีนี้
    // ตามกฎหมายจำกัด “5 รอบระยะเวลาบัญชี” ไม่ใช่ 5 ปีปฏิทิน
    // ฟอร์มจึงให้ระบุลำดับรอบโดยตรง และใช้รอบที่เก่าสุดก่อน
    var lossKeys = ['lossYear5', 'lossYear4', 'lossYear3', 'lossYear2', 'lossYear1'];
    var lossRows = lossKeys.map(function (key, index) { var period = 5 - index; return { amount: n(form, key), period: period, date: form.elements['lossDate' + period] ? form.elements['lossDate' + period].value : '' }; }).filter(function (row) { return row.amount > 0; });
    var lossAvailable = lossRows.reduce(function (sum, row) { return sum + row.amount; }, 0);
    var lossBudget = Math.max(0, profit), lossUsed = 0, lossUsedByYear = [];
    lossRows.forEach(function (row) {
      var used = Math.min(row.amount, lossBudget);
      lossBudget -= used; lossUsed += used;
      if (used > 0) lossUsedByYear.push(row.period + ' รอบก่อน' + (thaiDate(row.date) ? ' (สิ้นรอบ ' + thaiDate(row.date) + ')' : ' (ยังไม่ระบุวันสิ้นรอบ)') + ' ' + money(used));
    });
    var taxable = Math.max(0, profit - lossUsed);
    var smeEligible = filled(form, 'paidUpCapital') && n(form, 'paidUpCapital') <= 5000000 && salesServiceRevenue <= 30000000;
    var requestedCit = form.elements.cit.value;
    var taxType = requestedCit === 'sme' && smeEligible ? 'sme' : 'standard';
    var normalTax = taxSme(taxable, taxType);
    var specialRateApproved = form.elements.specialRateType.value === 'approved';
    var specialRate = n(form, 'specialRate');
    var tax = specialRateApproved ? taxable * specialRate / 100 : normalTax;
    var withholdingCredits = n(form, 'withholdingCredits'), halfYearCredits = n(form, 'halfYearCredits');
    var credits = withholdingCredits + halfYearCredits, balance = tax - credits;
    var effective = profit > 0 ? tax / profit * 100 : 0, isRefund = balance < 0, isLoss = profit < 0;
    var zeroReason = isLoss ? 'loss' : (lossUsed >= profit && profit > 0 ? 'carry-loss' : (specialRateApproved && tax === 0 && taxable > 0 ? 'special-exempt' : (taxType === 'sme' && taxable <= 300000 ? 'sme-exempt' : 'zero')));
    var result = root.querySelector('[data-corporate-result]');
    if (result) { result.classList.toggle('is-pay', balance > 0); result.classList.toggle('is-refund', isRefund); result.classList.toggle('is-zero', balance === 0); }
    set(root, 'corporateLabel', isRefund ? 'ภาษีคาดว่าได้เครดิตคืน' : (zeroReason === 'loss' ? 'ไม่มีภาษี (ขาดทุนสุทธิ)' : (zeroReason === 'carry-loss' ? 'ไม่มีภาษี (ใช้ขาดทุนยกมา)' : (zeroReason === 'special-exempt' ? 'ไม่มีภาษี (สิทธิ BOI / เขตส่งเสริม)' : (zeroReason === 'sme-exempt' ? 'ไม่มีภาษี (กำไรอยู่ในช่วงยกเว้น SME)' : 'ภาษีที่ต้องชำระโดยประมาณ')))));
    set(root, 'corporateBalance', money(Math.abs(balance)));
    set(root, 'corporateResultSub', isRefund ? 'เครดิตภาษีมากกว่าภาษีที่คำนวณได้ ' + money(Math.abs(balance)) : (zeroReason === 'loss'
      ? 'ขาดทุนสุทธิทางภาษี ' + money(Math.abs(profit)) + ' สำหรับรอบบัญชีนี้'
      : (zeroReason === 'carry-loss' ? 'ใช้ขาดทุนยกมา ' + money(lossUsed) + ' จนฐานภาษีคงเหลือ 0 บาท'
        : (zeroReason === 'special-exempt' ? 'ใช้สิทธิ BOI / เขตส่งเสริมอัตรา 0% กับฐานภาษี ' + money(taxable) : (zeroReason === 'sme-exempt' ? 'ฐานภาษี ' + money(taxable) + ' ไม่เกิน 300,000 บาท จึงได้รับยกเว้นภาษี SME' : (totalRevenue > 0 ? 'สำหรับรอบบัญชีนี้' : 'กรอกรายได้เพื่อเริ่มคำนวณ'))))));
    set(root, 'corporateAccountingProfit', signedMoney(accountingProfit));
    set(root, 'corporateAddBacks', '+' + money(addBacks));
    set(root, 'corporateDeductions', '−' + money(additionalDeductions));
    set(root, 'corporateDonationDeduction', '−' + money(donationDeduction));
    set(root, 'corporateProfit', signedMoney(profit));
    set(root, 'corporateLossUsed', '−' + money(lossUsed));
    set(root, 'corporateTaxable', money(taxable));
    set(root, 'corporateTax', money(tax));
    set(root, 'corporateWithholdingCredits', '−' + money(withholdingCredits));
    set(root, 'corporateHalfYearCredits', '−' + money(halfYearCredits));
    set(root, 'corporateCredits', '−' + money(credits));
    set(root, 'corporateRate', effective.toLocaleString('th-TH', { maximumFractionDigits: 2 }) + '%');
    set(root, 'corporateDonationNote', preDonationProfit <= 0 && donationInput > 0
      ? 'ปีนี้ไม่มีกำไรสุทธิก่อนหักเงินบริจาค จึงยังใช้สิทธิหักเงินบริจาคไม่ได้'
      : donationInput > donationDeduction
      ? 'เงินบริจาคที่กรอกเกินเพดาน ใช้หักได้ ' + money(donationDeduction) + ' จากเพดาน 2% ของกำไรสุทธิก่อนหักเงินบริจาค'
      : (donationInput > 0 ? 'เงินบริจาคที่กรอกอยู่ภายในเพดาน 2% ของกำไรสุทธิก่อนหักเงินบริจาค' : ''));
    set(root, 'corporateAdditionalDeductionNote', additionalDeductionInput > additionalDeduction
      ? 'สิทธิหักเพิ่มที่ใช้ได้ถูกจำกัดเหลือ ' + money(additionalDeduction) + ' ตามเพดานสิทธิที่กรอก'
      : (additionalDeduction > 0 ? 'ใช้สิทธิหักเพิ่มประเภท ' + ({ boi: 'BOI / เขตส่งเสริม', rnd: 'วิจัยและพัฒนา / มาตรการรัฐ', other: 'อื่นที่มีหลักฐาน' }[additionalType] || 'ที่ระบุ') + ' จำนวน ' + money(additionalDeduction) : ''));
    set(root, 'corporateMethod', specialRateApproved
      ? 'ภาษีปกติก่อนใช้สิทธิ ' + money(normalTax) + ' · ใช้อัตราพิเศษตามที่ระบุ'
      : taxType === 'sme'
      ? 'ใช้อัตรา SME: ยกเว้นกำไร 300,000 บาทแรก, 15% สำหรับส่วนถัดไปถึง 3,000,000 บาท, และ 20% สำหรับส่วนที่เกิน'
      : 'ใช้อัตราบริษัททั่วไป 20% ของกำไรสุทธิทางภาษี');
    set(root, 'corporateSpecialRateNote', specialRateApproved
      ? 'ใช้สิทธิ BOI / เขตส่งเสริมในอัตรา ' + specialRate.toLocaleString('th-TH', { maximumFractionDigits: 2 }) + '% กับฐานภาษีทั้งหมด ' + money(taxable) + ' โปรดใช้เฉพาะเมื่อหนังสืออนุมัติครอบคลุมกำไรทั้งหมดนี้'
      : '');
    set(root, 'corporateSmeStatus', requestedCit !== 'sme' ? 'เลือกใช้อัตราบริษัททั่วไป 20%' : (smeEligible
      ? 'ตรวจสิทธิ SME ผ่าน: ทุนชำระแล้วไม่เกิน 5 ล้านบาท และรายได้ไม่เกิน 30 ล้านบาท'
      : 'ไม่ใช้อัตรา SME: กรุณาตรวจทุนชำระแล้วและรายได้จากการขาย/บริการให้ครบตามเกณฑ์ ระบบใช้อัตราทั่วไป 20%'));
    set(root, 'corporateLossNote', lossAvailable > lossUsed
      ? 'ใช้ขาดทุนยกมาตามลำดับเก่าสุดก่อน: ' + lossUsedByYear.join(', ') + ' · คงเหลือ ' + money(lossAvailable - lossUsed)
      : (lossUsed > 0 ? 'ใช้ขาดทุนยกมาตามลำดับเก่าสุดก่อน: ' + lossUsedByYear.join(', ') : ''));
  }
  // แถบสรุปติดล่างจอ (มือถือ): คัดลอกจากการ์ดผลลัพธ์ และซ่อนเมื่อเห็นการ์ดแล้ว — เหมือนแท็บบุคคลธรรมดา
  function syncDock(form) {
    var root = form.closest('.sme-tax-layout'), dock = root.querySelector('.tax-dock');
    ['Label', 'Balance', 'ResultSub'].forEach(function (k) { set(root, 'dock' + k, root.querySelector('[data-out="corporate' + k + '"]').textContent); });
    dock.dataset.state = root.querySelector('.is-refund') ? 'refund' : 'pay';
  }
  function initDock(form) {
    var root = form.closest('.sme-tax-layout');
    ['input', 'change'].forEach(function (ev) { form.addEventListener(ev, function () { syncDock(form); }); });
    form.addEventListener('reset', function () { setTimeout(function () { syncDock(form); }); });
    new IntersectionObserver(function (es) { root.querySelector('.tax-dock').classList.toggle('is-off', es[0].isIntersecting); }).observe(root.querySelector('[data-corporate-result]'));
  }
  function compare(form) { var root=form.closest('.sme-tool'), gross=n(form,'revenue'), profit=Math.max(0,gross-n(form,'expenses')), pbase=Math.max(0,profit-n(form,'deductions')), progressive=taxPersonal(pbase), flat=gross>=120000?gross*.005:0; if(flat<=5000) flat=0; var ptax=Math.max(progressive,flat), requestedCit=form.elements.cit.value, smeEligible=filled(form,'paidUpCapital') && n(form,'paidUpCapital')<=5000000 && gross<=30000000, taxType=requestedCit==='sme' && smeEligible?'sme':'standard', ctax=taxSme(profit,taxType); set(root,'personalTax',money(ptax)); set(root,'companyTax',money(ctax)); set(root,'personalBase','ฐานภาษี '+money(pbase)+' · ขั้นบันได '+money(progressive)+' / วิธี 0.5% '+money(flat)); set(root,'companyBase','กำไรก่อนภาษี '+money(profit)); var d=ptax-ctax; set(root,'compareAnswer',d===0?'ภาษีโดยประมาณใกล้เคียงกัน':(d>0?'บริษัทต่ำกว่าประมาณ ':'บุคคลธรรมดาต่ำกว่าประมาณ ')+money(Math.abs(d))+' ต่อปี'); set(root,'compareSmeStatus',requestedCit!=='sme'?'เลือกใช้อัตราบริษัททั่วไป 20%':(smeEligible?'ตรวจสิทธิ SME ผ่าน: ทุนชำระแล้วไม่เกิน 5 ล้านบาท และรายได้ขาย/บริการไม่เกิน 30 ล้านบาท':'ไม่ใช้อัตรา SME: กรุณากรอกทุนชำระแล้วและตรวจรายได้ขาย/บริการ ระบบใช้อัตราทั่วไป 20%')); }
  function wht(form) { var root=form.closest('.sme-tool'), amount=n(form,'amount'), rate=n(form,'rate'), tax=amount*rate/100, recipient=form.elements.recipient.value; set(root,'whtTax',money(tax)); set(root,'whtNet',money(amount-tax)); set(root,'whtNetLine',money(amount-tax)); set(root,'whtRate',rate.toLocaleString('th-TH',{maximumFractionDigits:2})+'%'); set(root,'whtNote',recipient==='foreign'?'ผู้รับต่างประเทศหรือกรณีพิเศษอาจใช้อัตรา/อนุสัญญาภาษีซ้อนต่างจากรายการนี้ โปรดตรวจสอบก่อนจ่ายเงิน':'อัตรานี้เป็นข้อมูลเบื้องต้นสำหรับผู้รับเงินในไทย โปรดตรวจประเภทเงินได้และข้อยกเว้นก่อนออกหนังสือรับรอง'); }
  function breakeven(form) { var root=form.closest('.sme-tool'), fixed=n(form,'fixed'), price=n(form,'price'), variable=n(form,'variable'), margin=price-variable, units=margin>0?Math.ceil(fixed/margin):0, target=n(form,'target'); set(root,'beMargin',money(margin)); if(margin<=0){set(root,'beUnits','คำนวณไม่ได้');set(root,'beSales','ราคาขายต้องสูงกว่าต้นทุน');set(root,'beTarget','—');return;} set(root,'beUnits',units.toLocaleString('th-TH')+' หน่วย');set(root,'beSales',money(units*price));var surplus=target*margin-fixed;set(root,'beTarget',target?'กำไร/ขาดทุน '+(surplus>=0?'+':'-')+money(Math.abs(surplus)):'—'); }
  // ช่องเงิน (data-money): ใส่ลูกน้ำเมื่อออกจากช่อง เอาออกตอนแก้ — เหมือนแท็บบุคคลธรรมดา
  function moneyFocus(ev) { var el = ev.target; if (!el.matches('[data-money]')) return; el.value = el.value.trim() === '' ? '' : String(parse(el.value)); el.select(); }
  function moneyBlur(ev) { var el = ev.target; if (!el.matches('[data-money]') || el.value.trim() === '') return; el.value = parse(el.value).toLocaleString('th-TH', { maximumFractionDigits: 2 }); }
  // ปุ่มล้างข้อมูลอยู่ล่างสุด ใช้ปุ่มเดียวล้างทุกหัวข้อ
  document.addEventListener('click', function (ev) { if (ev.target.closest('[data-sme-reset]')) document.querySelectorAll('[data-sme-form]').forEach(function (form) { form.reset(); }); });
  document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('[data-sme-form]').forEach(function(form){var fn={corporate:corporate,compare:compare,wht:wht,break:breakeven}[form.dataset.smeForm];if(!fn)return;form.addEventListener('input',function(){fn(form);});form.addEventListener('change',function(ev){ if(form.dataset.smeForm==='wht'&&ev.target===form.elements.type) form.elements.rate.value=form.elements.type.value;fn(form);});form.addEventListener('reset',function(){setTimeout(function(){fn(form);});});form.addEventListener('focusin',moneyFocus);form.addEventListener('focusout',moneyBlur);fn(form);if(form.dataset.smeForm==='corporate'&&typeof IntersectionObserver!=='undefined')initDock(form);});});
})();
