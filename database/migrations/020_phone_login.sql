-- 020: เข้าสู่ระบบด้วยเบอร์โทร — เก็บเบอร์แบบมาตรฐาน (ตัวเลขล้วน เช่น 0812345678) ไม่ซ้ำกันทั้งระบบ
SET NAMES utf8mb4;
ALTER TABLE users
  ADD COLUMN phone_login VARCHAR(16) NULL AFTER phone,
  ADD UNIQUE KEY uq_users_phone_login (phone_login);