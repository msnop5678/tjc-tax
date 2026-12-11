-- =====================================================
-- acct_market : ข้อมูลตั้งต้น
-- ข้อมูลภาษีอ้างอิงกฎหมายที่ใช้กับปีภาษี 2568
-- ต้องตรวจสอบกับประกาศกรมสรรพากรก่อนเปิดใช้ปี 2569
-- =====================================================
SET NAMES utf8mb4;

INSERT INTO tax_years (year, is_active, notes) VALUES
(2569, 1, 'ค่าตั้งต้นคัดลอกจากปี 2568 - ต้องตรวจสอบกับประกาศกรมสรรพากรก่อนเปิดใช้')
ON DUPLICATE KEY UPDATE notes = VALUES(notes);

-- ขั้นบันไดภาษีเงินได้บุคคลธรรมดา
INSERT IGNORE INTO tax_brackets (year, min_income, max_income, rate_pct) VALUES
(2569,       0,  150000,  0),
(2569,  150000,  300000,  5),
(2569,  300000,  500000, 10),
(2569,  500000,  750000, 15),
(2569,  750000, 1000000, 20),
(2569, 1000000, 2000000, 25),
(2569, 2000000, 5000000, 30),
(2569, 5000000,    NULL, 35);

-- หักค่าใช้จ่าย (แบบเหมา)
INSERT IGNORE INTO tax_expense_rules (year, income_type, label_th, pct, max_amount) VALUES
(2569, '40(1-2)', 'เงินเดือน ค่าจ้าง / รับจ้างทั่วไป ค่านายหน้า', 50, 100000),
(2569, '40(3)',   'ค่าลิขสิทธิ์ (หักเหมาได้ 50% ไม่เกิน 100,000)', 50, 100000),
(2569, '40(5)',   'ค่าเช่าบ้าน/อาคาร', 30, NULL),
(2569, '40(6)',   'วิชาชีพอิสระ (ประกอบโรคศิลปะ)', 60, NULL),
(2569, '40(6)x',  'วิชาชีพอิสระอื่น (บัญชี กฎหมาย วิศวะ สถาปัตย์ ประณีตศิลปกรรม)', 30, NULL),
(2569, '40(7)',   'รับเหมาที่ผู้รับเหมาจัดหาสัมภาระ', 60, NULL),
(2569, '40(8)',   'ธุรกิจ พาณิชย์ ขายของออนไลน์ และอื่น ๆ', 60, NULL);

-- ค่าลดหย่อน
REPLACE INTO tax_deduction_rules
(year, code, label_th, max_amount, max_pct, pct_base, per_unit, max_units, group_code, sort_order) VALUES
(2569, 'senior_exempt',    'อายุ 65 ปีขึ้นไป หรือเป็นผู้พิการ (มีบัตรประจำตัวคนพิการ)', 190000, NULL, 'income', 0, 1, NULL, 5),
(2569, 'personal',       'ลดหย่อนส่วนตัว',                                   60000, NULL, 'income', 0, NULL, NULL, 10),
(2569, 'spouse',           'คู่สมรส (ไม่มีเงินได้)',                           60000, NULL, 'income', 0, 1,    NULL, 20),
(2569, 'child',            'บุตร (ต่อคน)',                                     30000, NULL, 'income', 1, NULL, NULL, 30),
(2569, 'child_2nd_2561',   'บุตรคนที่ 2 ขึ้นไป เกิดตั้งแต่ปี 2561 (ต่อคน)',      60000, NULL, 'income', 1, NULL, NULL, 31),
(2569, 'prenatal',         'ฝากครรภ์และคลอดบุตร',                              60000, NULL, 'income', 0, NULL, NULL, 32),
(2569, 'parent',           'อุปการะบิดามารดา (ต่อคน สูงสุด 4 คน)',              30000, NULL, 'income', 1, 4,    NULL, 40),
(2569, 'disabled',         'อุปการะผู้พิการ/ทุพพลภาพ (ต่อคน)',                  60000, NULL, 'income', 1, NULL, NULL, 41),
(2569, 'social_security',  'เงินสมทบประกันสังคม',                              10500, NULL, 'income', 0, NULL, NULL, 50),
(2569, 'life_ins',         'เบี้ยประกันชีวิต / เงินฝากแบบมีประกัน',             100000, NULL, 'income', 0, NULL, 'life_health', 60),
(2569, 'health_ins',       'เบี้ยประกันสุขภาพตนเอง',                            25000, NULL, 'income', 0, NULL, 'life_health', 61),
(2569, 'parent_health_ins','เบี้ยประกันสุขภาพบิดามารดา',                       15000, NULL, 'income', 0, NULL, NULL, 62),
(2569, 'pension_ins',      'เบี้ยประกันชีวิตแบบบำนาญ',                        200000, 15,   'income', 0, NULL, 'retirement', 70),
(2569, 'pvd',              'กองทุนสำรองเลี้ยงชีพ / กบข.',                      500000, 15,   'salary', 0, NULL, 'retirement', 71),
(2569, 'rmf',              'กองทุน RMF',                                        500000, 30,   'income', 0, NULL, 'retirement', 72),
(2569, 'ssf',              'กองทุน SSF',                                        200000, 30,   'income', 0, NULL, 'retirement', 73),
(2569, 'nsf',              'กองทุนการออมแห่งชาติ (กอช.)',                       30000, NULL, 'income', 0, NULL, 'retirement', 74),
(2569, 'thai_esg',         'กองทุน Thai ESG / Thai ESGX (เงินลงทุนใหม่)',        300000, 30,   'income', 0, NULL, NULL, 80),
(2569, 'thai_esgx_ltf',    'Thai ESGX ส่วนที่สับเปลี่ยนจาก LTF (ทยอยใช้สิทธิ)',  50000, NULL, 'income', 0, NULL, NULL, 81),
(2569, 'home_loan',        'ดอกเบี้ยเงินกู้ซื้อที่อยู่อาศัย',                    100000, NULL, 'income', 0, NULL, NULL, 90),
(2569, 'solar_rooftop',    'ติดตั้ง Solar Rooftop ที่อยู่อาศัย',                200000, NULL, 'income', 0, NULL, NULL, 92),
(2569, 'social_enterprise','เงินลงทุนในวิสาหกิจเพื่อสังคม',                    100000, NULL, 'income', 0, NULL, NULL, 95),
(2569, 'political',        'บริจาคพรรคการเมือง',                                10000, NULL, 'income', 0, NULL, NULL, 110),
(2569, 'donation_edu',     'บริจาคการศึกษา/กีฬา/โรงพยาบาลรัฐ (หักได้ 2 เท่า)',   NULL, NULL, 'income', 0, NULL, 'donation', 120),
(2569, 'donation_general', 'บริจาคทั่วไป',                                       NULL, NULL, 'income', 0, NULL, 'donation', 121);

-- เพดานรวมของกลุ่มค่าลดหย่อน
REPLACE INTO tax_group_caps (year, group_code, label_th, max_amount, max_pct) VALUES
(2569, 'retirement',  'กลุ่มเกษียณ (SSF, RMF, PVD, ประกันบำนาญ, กอช.) รวมไม่เกิน', 500000, NULL),
(2569, 'life_health', 'ประกันชีวิต + ประกันสุขภาพตนเอง รวมไม่เกิน',               100000, NULL),
(2569, 'donation',    'เงินบริจาค ไม่เกิน % ของเงินได้หลังหักค่าใช้จ่ายและค่าลดหย่อน', NULL, 10);

-- บริการของนักบัญชี
INSERT IGNORE INTO services (name) VALUES
('รับทำบัญชีรายเดือน'),
('ยื่นภาษีเงินได้บุคคลธรรมดา'),
('ยื่นภาษีนิติบุคคล (ภ.ง.ด.50/51)'),
('ภาษีมูลค่าเพิ่ม (ภ.พ.30)'),
('ภาษีหัก ณ ที่จ่าย'),
('ประกันสังคม / เงินเดือน'),
('ปิดงบการเงิน'),
('ตรวจสอบบัญชี (CPA)'),
('จดทะเบียนบริษัท / ห้างหุ้นส่วน'),
('วางแผนภาษี'),
('ที่ปรึกษาบัญชีและภาษี');

-- หมวดหมู่สินค้า
INSERT IGNORE INTO categories (name, slug) VALUES
('Template Excel บัญชี',        'excel-accounting'),
('เงินเดือนและประกันสังคม',      'payroll'),
('ภาษีซื้อ-ภาษีขาย / VAT',        'vat'),
('ภาษีหัก ณ ที่จ่าย',             'withholding-tax'),
('งบการเงิน',                    'financial-statements'),
('ทะเบียนทรัพย์สิน / ค่าเสื่อม',  'fixed-assets'),
('สต๊อกสินค้า / ต้นทุน',          'inventory-costing'),
('งบประมาณ / Cash Flow',         'budget-cashflow'),
('วางแผนภาษีบุคคล',              'personal-tax-planning'),
('แบบฟอร์ม / เอกสารธุรกิจ',       'business-forms'),
('คู่มือ / E-book',              'ebook');
