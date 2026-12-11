-- เวลาที่เปลี่ยนรหัสผ่านล่าสุด: session ที่เข้าสู่ระบบก่อนเวลานี้ (อุปกรณ์อื่น) จะถูกออกจากระบบอัตโนมัติ
ALTER TABLE users ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL AFTER password_hash;
