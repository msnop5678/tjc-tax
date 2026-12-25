-- นัดที่ยกเลิกแล้วต้องไม่กันเวลา: ห้ามเวลาซ้ำเฉพาะนัดที่ยังใช้อยู่ (active_slot เป็น NULL เมื่อยกเลิก)
ALTER TABLE consultation_bookings
  ADD COLUMN IF NOT EXISTS active_slot DATETIME AS (IF(status = 'cancelled', NULL, scheduled_at)) VIRTUAL AFTER scheduled_at,
  ADD UNIQUE KEY IF NOT EXISTS uq_consult_booking_active (offer_id, active_slot),
  DROP KEY IF EXISTS uq_consult_booking_slot;
