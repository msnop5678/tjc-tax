// รัน: node tests/calculators/tax-engine.test.js
// ดึงกฎภาษีจริงจากฐานข้อมูลผ่าน PHP แล้วทดสอบกับตัวเลขที่คำนวณมือไว้
'use strict';
const { execFileSync } = require('child_process');
const path = require('path');
const assert = require('assert');
const Tax = require('../../public/assets/js/tax-engine.js');

const PHP = process.env.PHP_BIN || (process.platform !== 'win32' ? 'php' : execFileSync('powershell',
  ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', path.join(__dirname, '..', '..', 'tools', 'dev', 'find-php.ps1')], { encoding: 'utf8' }).trim());
const rules = JSON.parse(execFileSync(PHP, [path.join(__dirname, '..', '..', 'tools', 'dev', 'dump-rules.php')], { encoding: 'utf8' }));

let passed = 0;
function test(name, fn) {
  try { fn(); passed++; console.log('  ✓ ' + name); }
  catch (e) { console.error('  ✗ ' + name + '\n    ' + e.message); process.exitCode = 1; }
}
const calc = (income, ded = {}, withheld = 0) => Tax.calculate(rules, { income, ded, withheld });
const line = (r, code) => r.deductions.lines.find(l => l.code === code);

console.log('ปีภาษี ' + rules.year);

test('เงินเดือน 50,000/เดือน + ประกันสังคม 9,000 → ภาษี 20,600', () => {
  const r = calc({ '40(1)': 600000 }, { social_security: 9000 });
  assert.strictEqual(r.expenses.total, 100000);
  assert.strictEqual(r.netIncome, 431000);
  assert.strictEqual(r.tax, 20600);
  assert.strictEqual(r.marginalRate, 10);
});

test('ประกันสังคมปี 2569 สูงสุด 10,500 (875 × 12)', () => {
  const r = calc({ '40(1)': 600000 }, { social_security: 12000 });
  assert.strictEqual(line(r, 'social_security').claimed, 10500);
  assert.strictEqual(line(r, 'social_security').capped, true);
  assert.strictEqual(r.netIncome, 429500);
  assert.strictEqual(r.tax, 20450);
});

test('ไม่มี Easy E-Receipt ในปี 2569', () => {
  assert.ok(!rules.deductions.easy_ereceipt);
});

test('ไม่มี SSF ในปี 2569 (ใช้สิทธิได้ถึงปีภาษี 2567)', () => {
  assert.ok(!rules.deductions.ssf);
  assert.ok(!rules.groups.retirement.label.includes('SSF'));
});

test('อายุ 65+: เงินเดือน 600k ยกเว้น 190k ก่อนหักค่าใช้จ่าย → ภาษี 5,000', () => {
  // 600k − 190k = 410k → ค่าใช้จ่าย 100k → ลดหย่อน 60k → สุทธิ 250k → (250k−150k)×5% = 5,000
  const r = calc({ '40(1)': 600000 }, { senior_exempt: 1 });
  assert.strictEqual(r.totalIncome, 600000);
  assert.strictEqual(r.exempt, 190000);
  assert.strictEqual(r.expenses.total, 100000);
  assert.strictEqual(r.netIncome, 250000);
  assert.strictEqual(r.tax, 5000);
  assert.ok(!line(r, 'senior_exempt'), 'ไม่แสดงเป็นค่าลดหย่อน');
});

test('อายุ 65+: เงินได้ต่ำกว่า 190k → ยกเว้นเท่าที่มี ภาษี 0', () => {
  const r = calc({ '40(1)': 150000 }, { senior_exempt: 1 });
  assert.strictEqual(r.exempt, 150000);
  assert.strictEqual(r.tax, 0);
});

test('อายุ 65+: หักจากเงินเดือนก่อน ส่วนที่เหลือหักจาก 40(8)', () => {
  const r = calc({ '40(1)': 100000, '40(8)': 500000 }, { senior_exempt: 1 });
  assert.strictEqual(r.exempt, 190000);
  assert.strictEqual(r.taxableSalary, 0);
  assert.strictEqual(r.expenses.total, 246000);   // 40(8) เหลือ 410k × 60%
});

test('เงินเดือน 30,000/เดือน → ภาษี 2,050', () => {
  const r = calc({ '40(1)': 360000 }, { social_security: 9000 });
  assert.strictEqual(r.netIncome, 191000);
  assert.strictEqual(r.tax, 2050);
});

test('รายได้ไม่ถึงเกณฑ์ → ภาษี 0', () => {
  assert.strictEqual(calc({ '40(1)': 300000 }).tax, 0);   // 300k-100k-60k = 140k
});

test('ภาษีหัก ณ ที่จ่ายเกิน → ได้คืน', () => {
  const r = calc({ '40(1)': 600000 }, { social_security: 9000 }, 25000);
  assert.strictEqual(r.balance, -4400);
});

test('40(1)+40(2) ใช้เพดานหักค่าใช้จ่าย 100,000 ร่วมกัน', () => {
  const r = calc({ '40(1)': 150000, '40(2)': 150000 });
  assert.strictEqual(r.expenses.total, 100000);
});

test('ขายของออนไลน์ 40(8) 1 ล้าน → ขั้นบันได 11,500 (วิธี 0.5% = 5,000 ได้ยกเว้น)', () => {
  const r = calc({ '40(8)': 1000000 });
  assert.strictEqual(r.expenses.total, 600000);
  assert.strictEqual(r.netIncome, 340000);
  assert.strictEqual(r.taxFlat, 0);
  assert.strictEqual(r.tax, 11500);
});

test('40(8) 3 ล้าน → 150,000', () => {
  const r = calc({ '40(8)': 3000000 });
  assert.strictEqual(r.netIncome, 1140000);
  assert.strictEqual(r.tax, 150000);
  assert.strictEqual(r.method, 'progressive');
});

test('ลดหย่อนจนเงินได้สุทธิเป็น 0 → ใช้วิธี 0.5% = 10,000', () => {
  const r = calc({ '40(8)': 2000000 }, { rmf: 500000, thai_esg: 300000 });
  assert.strictEqual(r.netIncome, 0);
  assert.strictEqual(r.tax, 10000);
  assert.strictEqual(r.method, 'flat');
});

test('RMF ไม่เกิน 30% ของเงินได้', () => {
  const r = calc({ '40(1)': 600000 }, { rmf: 200000 });
  assert.strictEqual(line(r, 'rmf').claimed, 180000);
  assert.strictEqual(line(r, 'rmf').capped, true);
});

test('กลุ่มเกษียณรวมไม่เกิน 500,000', () => {
  const r = calc({ '40(1)': 3000000 }, { rmf: 500000, pension_ins: 200000 });
  assert.strictEqual(line(r, 'rmf').claimed + line(r, 'pension_ins').claimed, 500000);
});

test('PVD 15% คิดจากเงินเดือน ไม่ใช่รายได้รวม', () => {
  const r = calc({ '40(1)': 100000, '40(8)': 900000 }, { pvd: 100000 });
  assert.strictEqual(line(r, 'pvd').claimed, 15000);
});

test('ประกันชีวิต + สุขภาพ รวมไม่เกิน 100,000', () => {
  const r = calc({ '40(1)': 1000000 }, { life_ins: 90000, health_ins: 25000 });
  assert.strictEqual(line(r, 'life_ins').claimed, 90000);
  assert.strictEqual(line(r, 'health_ins').claimed, 10000);
});

test('บิดามารดาไม่เกิน 4 คน / บุตรคิดต่อคน / คู่สมรส', () => {
  const r = calc({ '40(1)': 1000000 }, { parent: 6, child: 1, child_2nd_2561: 1, spouse: 1 });
  assert.strictEqual(line(r, 'parent').claimed, 120000);
  assert.strictEqual(line(r, 'child').claimed + line(r, 'child_2nd_2561').claimed, 90000);
  assert.strictEqual(line(r, 'spouse').claimed, 60000);
});

test('เงินบริจาคไม่เกิน 10% ของเงินได้หลังหักค่าใช้จ่ายและลดหย่อน', () => {
  const r = calc({ '40(1)': 600000 }, { donation_general: 100000 });
  assert.strictEqual(line(r, 'donation_general').claimed, 44000);
});

test('บริจาคการศึกษาหักได้ 2 เท่า', () => {
  const r = calc({ '40(1)': 600000 }, { donation_edu: 10000 });
  assert.strictEqual(line(r, 'donation_edu').claimed, 20000);
});

test('บริจาค 2 เท่าก็ไม่เกิน 10% ของเงินได้หลังหักค่าใช้จ่ายและลดหย่อน', () => {
  // ฐาน 600k − 100k − 60k = 440k → เพดาน 44,000 (บริจาค 30k × 2 = 60k ถูกตัด)
  const r = calc({ '40(1)': 600000 }, { donation_edu: 30000 });
  assert.strictEqual(line(r, 'donation_edu').claimed, 44000);
  assert.strictEqual(line(r, 'donation_edu').capped, true);
});

test('บริจาคทั่วไปคิดเพดานจากฐานที่หักบริจาค 2 เท่าแล้ว', () => {
  // ฐาน 440k: การศึกษา 10k×2 = 20k → ฐานเหลือ 420k → บริจาคทั่วไปไม่เกิน 42,000
  const r = calc({ '40(1)': 600000 }, { donation_edu: 10000, donation_general: 100000 });
  assert.strictEqual(line(r, 'donation_edu').claimed, 20000);
  assert.strictEqual(line(r, 'donation_general').claimed, 42000);
});

test('บริจาคพรรคการเมืองแยกเพดาน 10,000 ไม่นับรวมกลุ่มบริจาค', () => {
  const r = calc({ '40(1)': 600000 }, { political: 20000 });
  assert.strictEqual(line(r, 'political').claimed, 10000);
});

test('Thai ESGX จาก LTF ไม่เกิน 50,000 / Solar Rooftop ไม่เกิน 200,000 / วิสาหกิจเพื่อสังคม ไม่เกิน 100,000', () => {
  const r = calc({ '40(1)': 3000000 }, { thai_esgx_ltf: 80000, solar_rooftop: 250000, social_enterprise: 150000 });
  assert.strictEqual(line(r, 'thai_esgx_ltf').claimed, 50000);
  assert.strictEqual(line(r, 'solar_rooftop').claimed, 200000);
  assert.strictEqual(line(r, 'social_enterprise').claimed, 100000);
});

test('Thai ESGX จาก LTF แยกจากเพดาน Thai ESG 300,000 และกลุ่มเกษียณ', () => {
  const r = calc({ '40(1)': 3000000 }, { thai_esg: 300000, thai_esgx_ltf: 50000, rmf: 500000 });
  assert.strictEqual(line(r, 'thai_esg').claimed, 300000);
  assert.strictEqual(line(r, 'thai_esgx_ltf').claimed, 50000);
  assert.strictEqual(line(r, 'rmf').claimed, 500000);
});

test('ไม่มีรายได้ → ไม่มีค่าลดหย่อน ภาษี 0', () => {
  const r = calc({}, { rmf: 100000 });
  assert.strictEqual(r.deductions.total, 0);
  assert.strictEqual(r.tax, 0);
});

test('วางแผน: เงินเดือน 600k ซื้อ RMF เพิ่มได้ 180,000 ประหยัด 15,550', () => {
  const p = Tax.plan(rules, { income: { '40(1)': 600000 }, ded: { social_security: 9000 } });
  const s = p.suggestions.find(x => x.code === 'rmf');
  assert.strictEqual(s.room, 180000);
  assert.strictEqual(s.saving, 15550);
});

test('วางแผน: กลุ่มเกษียณเต็มแล้ว → ไม่แนะนำ RMF/ประกันบำนาญ/กอช.', () => {
  const p = Tax.plan(rules, { income: { '40(1)': 3000000 }, ded: { rmf: 500000 } });
  assert.ok(!p.suggestions.some(x => ['rmf', 'pension_ins', 'nsf'].includes(x.code)));
  assert.ok(p.suggestions.some(x => x.code === 'thai_esg'));
});

console.log(`\n${passed} ผ่าน` + (process.exitCode ? ' (มีบางข้อไม่ผ่าน)' : ''));
