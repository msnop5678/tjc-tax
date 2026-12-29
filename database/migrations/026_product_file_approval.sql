-- 026: จำว่าไฟล์สินค้าเวอร์ชันไหนผ่านการตรวจแล้ว ผู้ซื้อดาวน์โหลดได้เฉพาะเวอร์ชันที่ผ่าน (approved_at ไม่ว่าง)
-- ต้องรันก่อนใช้โค้ดชุดที่มาพร้อมกัน

-- เติมค่าให้ไฟล์เดิมเฉพาะครั้งแรก: ถ้ารันซ้ำตอนมีไฟล์ที่ผ่านแล้ว จะไม่ไปอนุมัติไฟล์ที่ยังรอตรวจ
ALTER TABLE product_files ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL AFTER scanned_at;
SET @first_run = (SELECT COUNT(*) = 0 FROM product_files WHERE approved_at IS NOT NULL);

-- สินค้าที่ขายหรือซ่อนอยู่ = ผ่านทุกไฟล์ / สถานะอื่น = ผ่านเฉพาะไฟล์ที่มีก่อนอนุมัติครั้งล่าสุด
-- ใช้วันที่อัปโหลดเป็นวันที่ผ่าน เพื่อไม่ให้ผู้ซื้อเดิมทุกคนเห็นป้าย "มีเวอร์ชันใหม่"
UPDATE product_files f JOIN products p ON p.id = f.product_id
SET f.approved_at = f.created_at
WHERE @first_run AND (p.status IN ('approved', 'hidden') OR f.created_at <= COALESCE(
  (SELECT MAX(e.created_at) FROM product_events e WHERE e.product_id = p.id AND e.action IN ('approve', 'reinstate')), p.approved_at));
