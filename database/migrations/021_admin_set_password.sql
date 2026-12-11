-- 021: รหัสผ่านที่แอดมินตั้งให้ (เพิ่มผู้ใช้ทดสอบ / ตั้งรหัสใหม่) เก็บแบบเข้ารหัสถอดกลับได้ ให้แอดมินเปิดดูได้
-- ล้างเป็น NULL ทันทีเมื่อผู้ใช้ตั้งรหัสเอง (Auth::setPassword) — รหัสที่ผู้ใช้ตั้งเองยังเป็นแบบทางเดียว ดูไม่ได้
ALTER TABLE users ADD COLUMN IF NOT EXISTS admin_pw TEXT NULL AFTER password_hash;