-- 019: เครื่องที่จดจำไว้ — กรอกรหัส 2 ขั้นครั้งแรกของเครื่อง แล้วเครื่องนั้นไม่ต้องกรอกอีก (จนหมดอายุ / เปลี่ยนรหัสผ่าน / นำออก)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS trusted_devices (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NOT NULL,
  selector      CHAR(24)     NOT NULL,
  token_hash    CHAR(64)     NOT NULL,
  label         VARCHAR(120) NOT NULL DEFAULT '',
  ip            VARCHAR(45)  NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at    DATETIME     NOT NULL,
  UNIQUE KEY uq_trusted_selector (selector),
  KEY idx_trusted_user (user_id),
  CONSTRAINT fk_trusted_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
