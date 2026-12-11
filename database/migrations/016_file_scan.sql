-- 016: ผลสแกนมัลแวร์ (ClamAV) ของไฟล์สินค้า
SET NAMES utf8mb4;

ALTER TABLE product_files ADD COLUMN IF NOT EXISTS scan_detail VARCHAR(255) NULL AFTER scan_status;
ALTER TABLE product_files ADD COLUMN IF NOT EXISTS scanned_at DATETIME NULL AFTER scan_detail;

-- เดิมระบบตั้ง 'clean' ให้ตอนแอดมินอนุมัติทั้งที่ไม่ได้สแกนจริง → คืนเป็น 'pending' ให้สแกนใหม่
UPDATE product_files SET scan_status = 'pending' WHERE scan_status = 'clean' AND scanned_at IS NULL;
