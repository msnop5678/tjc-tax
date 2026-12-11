-- 015: เปลี่ยน/เพิ่มอีเมล — แยก token ยืนยันอีเมลเดิม กับ token เปลี่ยนเป็นอีเมลใหม่
SET NAMES utf8mb4;

ALTER TABLE email_verifications ADD COLUMN IF NOT EXISTS purpose ENUM('verify','change') NOT NULL DEFAULT 'verify' AFTER email;
