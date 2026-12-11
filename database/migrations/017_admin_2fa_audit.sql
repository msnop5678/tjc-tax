-- 017: ยืนยันตัวตน 2 ขั้น (TOTP / แอป Authenticator) + บันทึกการกระทำของแอดมิน
SET NAMES utf8mb4;

ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) NULL AFTER password_changed_at;
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_enabled_at DATETIME NULL AFTER totp_secret;
-- ช่วงเวลา (30 วิ) ของรหัสที่ใช้ล่าสุด กันนำรหัสเดิมมาใช้ซ้ำ
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_last_step BIGINT NULL AFTER totp_enabled_at;

CREATE TABLE IF NOT EXISTS admin_audit_log (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id    BIGINT UNSIGNED NULL,
  page        VARCHAR(80)  NOT NULL,
  action      VARCHAR(60)  NOT NULL,
  target_id   VARCHAR(40)  NULL,
  detail      TEXT         NULL,
  ip          VARCHAR(45)  NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_admin (admin_id, id),
  KEY idx_audit_created (created_at),
  CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
