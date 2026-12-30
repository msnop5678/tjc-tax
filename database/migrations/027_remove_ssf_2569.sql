-- 027: เอา SSF ออกจากค่าลดหย่อนปี 2569: ใช้สิทธิจากเงินลงทุนใน SSF ได้ถึงปีภาษี 2567 เท่านั้น (ยังต้องยืนยันกับประกาศกรมสรรพากร)
SET NAMES utf8mb4;

DELETE FROM tax_deduction_rules WHERE year = 2569 AND code = 'ssf';

UPDATE tax_group_caps SET label_th = 'กลุ่มเกษียณ (RMF, PVD, ประกันบำนาญ, กอช.) รวมไม่เกิน'
WHERE year = 2569 AND group_code = 'retirement';
