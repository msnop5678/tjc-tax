'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const values = {};
const result = { classList: { toggle: function () {} } };
const root = {
  querySelector: function (selector) {
    if (selector === '[data-corporate-result]') return result;
    return { set textContent(value) { values[selector] = value; } };
  }
};
const field = function (value) { return { value: value }; };
const form = {
  dataset: { smeForm: 'corporate' },
  elements: {
    salesServiceRevenue: field(1500000), otherRevenue: field(0), deductibleExpenses: field(750000),
    incomeAddBack: field(10000), nonDeductibleExpenses: field(20000),
    depreciationAddBack: field(30000), interestAddBack: field(40000),
    donationDeduction: field(30000), additionalDeduction: field(5000), additionalDeductionCap: field(5000), additionalDeductionType: field('rnd'),
    paidUpCapital: field(1000000),
    lossDate1: field('2021-12-31'), lossYear1: field(40000),
    lossDate2: field('2022-12-31'), lossYear2: field(60000),
    lossDate3: field(''), lossYear3: field(0), lossDate4: field(''), lossYear4: field(0), lossDate5: field(''), lossYear5: field(0),
    withholdingCredits: field(20000),
    halfYearCredits: field(30000), cit: field('sme'), specialRateType: field('none'), specialRate: field(0)
  },
  closest: function (selector) { return selector === '.sme-tax-layout' ? root : null; },
  handlers: {},
  addEventListener: function (event, fn) { this.handlers[event] = fn; }
};
let ready;
const document = {
  addEventListener: function (event, fn) { if (event === 'DOMContentLoaded') ready = fn; },
  querySelectorAll: function () { return [form]; }
};

vm.runInNewContext(fs.readFileSync('public/assets/js/sme-calculators.js', 'utf8'), { document: document });
ready();

assert.strictEqual(values['[data-out="corporateAccountingProfit"]'], '฿750,000');
assert.strictEqual(values['[data-out="corporateAddBacks"]'], '+฿100,000');
assert.strictEqual(values['[data-out="corporateDeductions"]'], '−฿21,900');
assert.strictEqual(values['[data-out="corporateDonationDeduction"]'], '−฿16,900');
assert.strictEqual(values['[data-out="corporateProfit"]'], '฿828,100');
assert.strictEqual(values['[data-out="corporateTaxable"]'], '฿728,100');
assert.strictEqual(values['[data-out="corporateTax"]'], '฿64,215');
assert.strictEqual(values['[data-out="corporateLossUsed"]'], '−฿100,000');
assert.ok(values['[data-out="corporateLossNote"]'].includes('สิ้นรอบ 31/12/2564'));
assert.ok(values['[data-out="corporateLossNote"]'].includes('สิ้นรอบ 31/12/2565'));
form.elements.lossDate1.value = '';
form.handlers.input();
assert.ok(values['[data-out="corporateLossNote"]'].includes('ยังไม่ระบุวันสิ้นรอบ'));
form.elements.lossDate1.value = '2021-12-31';
assert.strictEqual(values['[data-out="corporateCredits"]'], '−฿50,000');
assert.strictEqual(values['[data-out="corporateBalance"]'], '฿14,215');
form.elements.additionalDeduction.value = 10000;
form.handlers.input();
assert.strictEqual(values['[data-out="corporateDeductions"]'], '−฿21,900');
assert.ok(values['[data-out="corporateAdditionalDeductionNote"]'].includes('ถูกจำกัด'));
form.elements.additionalDeductionType.value = 'none';
form.handlers.input();
assert.strictEqual(values['[data-out="corporateDeductions"]'], '−฿17,000');
form.elements.additionalDeductionType.value = 'rnd';
form.elements.additionalDeduction.value = 5000;

// เลือก SME แต่ทุนเกินเกณฑ์ ต้องใช้อัตราทั่วไป 20%
form.elements.paidUpCapital.value = 6000000;
form.handlers.input();
assert.strictEqual(values['[data-out="corporateTax"]'], '฿145,620');
form.elements.paidUpCapital.value = 1000000;
// สิทธิ BOI เป็นอัตราภาษีแยก ไม่ใช่รายการหักเพิ่ม
form.elements.specialRateType.value = 'approved';
form.elements.specialRate.value = 10;
form.handlers.input();
assert.strictEqual(values['[data-out="corporateTax"]'], '฿72,810');
form.elements.specialRateType.value = 'none';
form.elements.specialRate.value = 0;
// รายได้อื่นรวมในกำไร แต่ไม่ใช้ตัดสิทธิ SME ที่พิจารณาเฉพาะรายได้ขาย/บริการ
form.elements.otherRevenue.value = 50000000;
form.handlers.input();
assert.ok(values['[data-out="corporateSmeStatus"]'].includes('ตรวจสิทธิ SME ผ่าน'));
form.elements.otherRevenue.value = 0;

// ช่องเงินแสดงลูกน้ำ (1,500,000) ต้องอ่านค่าได้เท่าเดิม
form.elements.salesServiceRevenue.value = '1,500,000';
form.elements.deductibleExpenses.value = '750,000';
form.handlers.input();
assert.strictEqual(values['[data-out="corporateAccountingProfit"]'], '฿750,000');

// ขาดทุนบัญชีต้องยังคงอยู่ก่อนบวกกลับรายจ่ายต้องห้าม
form.elements.salesServiceRevenue.value = 100000;
form.elements.otherRevenue.value = 0;
form.elements.deductibleExpenses.value = 600000;
form.elements.incomeAddBack.value = 0;
form.elements.nonDeductibleExpenses.value = 900000;
form.elements.depreciationAddBack.value = 0;
form.elements.interestAddBack.value = 0;
form.elements.donationDeduction.value = 0;
form.elements.additionalDeduction.value = 0;
form.elements.lossYear1.value = 0;
form.elements.lossYear2.value = 0;
form.elements.withholdingCredits.value = 0;
form.elements.halfYearCredits.value = 0;
form.handlers.input();
assert.strictEqual(values['[data-out="corporateAccountingProfit"]'], '−฿500,000');
assert.strictEqual(values['[data-out="corporateProfit"]'], '฿400,000');
assert.strictEqual(values['[data-out="corporateTax"]'], '฿15,000');

// ยอดภาษีศูนย์ต้องอธิบายสาเหตุให้ต่างกัน
form.elements.nonDeductibleExpenses.value = 0;
form.handlers.input();
assert.strictEqual(values['[data-out="corporateLabel"]'], 'ไม่มีภาษี (ขาดทุนสุทธิ)');

form.elements.salesServiceRevenue.value = 500000;
form.elements.deductibleExpenses.value = 0;
form.elements.lossDate1.value = '2021-12-31';
form.elements.lossYear1.value = 500000;
form.handlers.input();
assert.strictEqual(values['[data-out="corporateLabel"]'], 'ไม่มีภาษี (ใช้ขาดทุนยกมา)');
// วันสิ้นรอบเป็นข้อมูลประกอบ: สิทธิใช้ยึดตามลำดับ 1–5 รอบบัญชีที่ผู้ใช้ระบุ
form.elements.lossDate1.value = '2020-12-31';
form.handlers.input();
assert.strictEqual(values['[data-out="corporateLabel"]'], 'ไม่มีภาษี (ใช้ขาดทุนยกมา)');

form.elements.salesServiceRevenue.value = 250000;
form.elements.lossYear1.value = 0;
form.handlers.input();
assert.strictEqual(values['[data-out="corporateLabel"]'], 'ไม่มีภาษี (กำไรอยู่ในช่วงยกเว้น SME)');

// เครดิตเกินต้องแสดงสถานะคืนภาษีก่อนสถานะภาษีศูนย์
form.elements.withholdingCredits.value = 1000;
form.handlers.input();
assert.strictEqual(values['[data-out="corporateLabel"]'], 'ภาษีคาดว่าได้เครดิตคืน');
form.elements.withholdingCredits.value = 0;

// เครื่องมือเปรียบเทียบต้องไม่ใช้อัตรา SME หากไม่ยืนยันทุนชำระแล้ว
const compareValues = {};
const compareRoot = { querySelector: function (selector) { return { set textContent(value) { compareValues[selector] = value; } }; } };
const compareForm = {
  dataset: { smeForm: 'compare' },
  elements: { revenue: field(1500000), expenses: field(750000), deductions: field(60000), paidUpCapital: field(''), cit: field('sme') },
  closest: function () { return compareRoot; }, handlers: {},
  addEventListener: function (event, fn) { this.handlers[event] = fn; }
};
let compareReady;
const compareDocument = { addEventListener: function (event, fn) { if (event === 'DOMContentLoaded') compareReady = fn; }, querySelectorAll: function () { return [compareForm]; } };
vm.runInNewContext(fs.readFileSync('public/assets/js/sme-calculators.js', 'utf8'), { document: compareDocument });
compareReady();
assert.strictEqual(compareValues['[data-out="companyTax"]'], '฿150,000');
compareForm.elements.paidUpCapital.value = 1000000;
compareForm.handlers.input();
assert.strictEqual(compareValues['[data-out="companyTax"]'], '฿67,500');
// รายได้ขาย/บริการเกิน 30 ล้านบาทแม้เพียงบาทเดียว ต้องใช้อัตราทั่วไป
compareForm.elements.revenue.value = 30000001;
compareForm.handlers.input();
assert.strictEqual(compareValues['[data-out="companyTax"]'], '฿5,850,000');

// หัก ณ ที่จ่าย: อัตราเปลี่ยนตามประเภทเฉพาะตอนเลือกประเภท อัตราที่พิมพ์เองต้องไม่ถูกทับ
const whtValues = {};
const whtRoot = { querySelector: function (selector) { return { set textContent(value) { whtValues[selector] = value; } }; } };
const whtForm = {
  dataset: { smeForm: 'wht' },
  elements: { type: field('3'), recipient: field('individual'), amount: field(10000), rate: field('3') },
  closest: function () { return whtRoot; }, handlers: {},
  addEventListener: function (event, fn) { this.handlers[event] = fn; }
};
let whtReady;
const whtDocument = { addEventListener: function (event, fn) { if (event === 'DOMContentLoaded') whtReady = fn; }, querySelectorAll: function () { return [whtForm]; } };
vm.runInNewContext(fs.readFileSync('public/assets/js/sme-calculators.js', 'utf8'), { document: whtDocument });
whtReady();
whtForm.elements.rate.value = '1.5';
whtForm.handlers.change({ target: whtForm.elements.rate });
assert.strictEqual(whtValues['[data-out="whtTax"]'], '฿150');
whtForm.elements.type.value = '5';
whtForm.handlers.change({ target: whtForm.elements.type });
assert.strictEqual(whtValues['[data-out="whtTax"]'], '฿500');
console.log('SME corporate calculator: pass');
