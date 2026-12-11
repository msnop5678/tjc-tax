-- 018: ทีมงานหลังบ้าน — ผู้ใช้คนใดก็ได้ที่เจ้าของระบบเพิ่มเข้ามา พร้อมสิทธิ์ทีละเมนู
-- (role = 'admin' คือเจ้าของระบบ มีทุกสิทธิ์เสมอ ไม่ต้องอยู่ในตารางนี้)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS admin_team (
  user_id     BIGINT UNSIGNED PRIMARY KEY,
  role_key    VARCHAR(20)  NOT NULL DEFAULT 'custom',
  perms       VARCHAR(500) NOT NULL DEFAULT '',
  added_by    BIGINT UNSIGNED NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_team_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_team_added_by FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
