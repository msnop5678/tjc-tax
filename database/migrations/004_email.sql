-- อีเมลแจ้งเตือน: กล่องจดหมายขาออก (queue) + ลืมรหัสผ่าน
CREATE TABLE IF NOT EXISTS email_outbox (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  to_email    VARCHAR(191) NOT NULL,
  to_name     VARCHAR(150) NULL,
  template    VARCHAR(50)  NOT NULL,
  subject     VARCHAR(255) NOT NULL,
  html        MEDIUMTEXT   NOT NULL,
  text_body   MEDIUMTEXT   NOT NULL,
  status      ENUM('queued','sending','sent','failed') NOT NULL DEFAULT 'queued',
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error  VARCHAR(500) NULL,
  send_after  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at     DATETIME NULL,
  INDEX idx_outbox_queue (status, send_after),
  INDEX idx_outbox_to (to_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_resets (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,          -- เก็บ hash ไม่เก็บ token จริง
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pr_user (user_id),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
