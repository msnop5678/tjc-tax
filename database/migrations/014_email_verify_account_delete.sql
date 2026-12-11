-- 014: ยืนยันอีเมล + ลบบัญชี (PDPA)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS email_verifications (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  email      VARCHAR(191) NOT NULL,              -- อีเมลที่ยืนยัน (ถ้าเปลี่ยนอีเมลภายหลัง ลิงก์เก่าใช้ไม่ได้)
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ev_user (user_id, created_at),
  CONSTRAINT fk_ev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- บัญชีที่ลบแล้ว: เก็บแถวไว้ (คำสั่งซื้อ/การโอนเงิน/เอกสารภาษีอ้างถึง) แต่ล้างข้อมูลส่วนตัวออก
ALTER TABLE users ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL;

-- บัญชีอีเมลที่มีอยู่ก่อนเปิดระบบยืนยันอีเมล ถือว่ายืนยันแล้ว (ไม่บล็อกผู้ใช้เดิม)
UPDATE users SET email_verified_at = created_at
WHERE email_verified_at IS NULL AND email NOT LIKE '%@noemail.invalid';
