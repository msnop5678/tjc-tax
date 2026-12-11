-- 013: ข้อความจากฟอร์มติดต่อเรา (แอดมินดูที่ admin/messages.php)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS contact_messages (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NULL,
  name       VARCHAR(150) NOT NULL,
  email      VARCHAR(191) NULL,
  phone      VARCHAR(30)  NULL,
  topic      VARCHAR(30)  NOT NULL,
  message    TEXT NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  status     ENUM('new','done') NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_cm_status (status, id),
  INDEX idx_cm_ip (ip, created_at),
  CONSTRAINT fk_cm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
