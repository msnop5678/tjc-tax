-- ค่าลดหย่อนเพิ่มเติมปีภาษี 2569 (อ้างอิงสรุปสิทธิลดหย่อน 2569 — ต้องยืนยันกับประกาศกรมสรรพากรก่อนยื่นจริง)
-- - Thai ESGX เงินลงทุนใหม่ปี 2569 ใช้เพดาน 300,000 ร่วมกับ Thai ESG → รวมเป็นรายการเดียว
-- - Thai ESGX ส่วนที่สับเปลี่ยนจาก LTF (มาตรการปี 2568) ทยอยใช้สิทธิปีละไม่เกิน 50,000
-- - Solar Rooftop ที่อยู่อาศัย ตามจริงไม่เกิน 200,000
-- - เงินลงทุนในวิสาหกิจเพื่อสังคม ไม่เกิน 100,000
SET NAMES utf8mb4;

UPDATE tax_deduction_rules SET label_th = 'กองทุน Thai ESG / Thai ESGX (เงินลงทุนใหม่)'
WHERE year = 2569 AND code = 'thai_esg';

REPLACE INTO tax_deduction_rules
(year, code, label_th, max_amount, max_pct, pct_base, per_unit, max_units, group_code, sort_order) VALUES
(2569, 'thai_esgx_ltf',     'Thai ESGX ส่วนที่สับเปลี่ยนจาก LTF (ทยอยใช้สิทธิ)', 50000,  NULL, 'income', 0, NULL, NULL, 81),
(2569, 'solar_rooftop',     'ติดตั้ง Solar Rooftop ที่อยู่อาศัย',              200000, NULL, 'income', 0, NULL, NULL, 92),
(2569, 'social_enterprise', 'เงินลงทุนในวิสาหกิจเพื่อสังคม',                 100000, NULL, 'income', 0, NULL, NULL, 95);
