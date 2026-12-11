-- ปรับกฎภาษีปี 2569 (ตรวจเมื่อ ธ.ค. 2569 — ยังต้องยืนยันกับประกาศกรมสรรพากรก่อนยื่นจริง)
-- 1) ประกันสังคม: เพดานค่าจ้างใหม่ 17,500 บาท (ปี 2569–2571) → เงินสมทบสูงสุด 875 × 12 = 10,500 บาท
-- 2) Easy E-Receipt: ไม่พบมาตรการสำหรับปีภาษี 2569 (ปี 2568 เป็นมาตรการสุดท้าย) → เอาออก
-- 3) เงินได้ที่ได้รับยกเว้นของผู้มีอายุ 65 ปีขึ้นไป / ผู้พิการ 190,000 บาท (tax-engine.js หักออกจากเงินได้ก่อนหักค่าใช้จ่าย)
SET NAMES utf8mb4;

UPDATE tax_deduction_rules SET max_amount = 10500 WHERE year = 2569 AND code = 'social_security';

DELETE FROM tax_deduction_rules WHERE year = 2569 AND code = 'easy_ereceipt';

REPLACE INTO tax_deduction_rules
(year, code, label_th, max_amount, max_pct, pct_base, per_unit, max_units, group_code, sort_order) VALUES
(2569, 'senior_exempt', 'อายุ 65 ปีขึ้นไป หรือเป็นผู้พิการ (มีบัตรประจำตัวคนพิการ)', 190000, NULL, 'income', 0, 1, NULL, 5);
