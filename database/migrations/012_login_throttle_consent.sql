-- 012: จำกัดการเดารหัสผ่าน (นับใน DB ตาม IP และชื่อบัญชี) + บันทึกเวลาให้ความยินยอม PDPA
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS login_attempts (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip         VARCHAR(45)  NOT NULL,
  login      VARCHAR(191) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_la_ip (ip, created_at),
  INDEX idx_la_login (login, created_at)
) ENGINE=InnoDB;

ALTER TABLE users ADD COLUMN IF NOT EXISTS terms_accepted_at DATETIME NULL;
ALTER TABLE provider_profiles ADD COLUMN IF NOT EXISTS consent_at DATETIME NULL;
