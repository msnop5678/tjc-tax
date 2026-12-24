-- ผู้เชี่ยวชาญตอบรับก่อน แล้วลูกค้าชำระเงินออนไลน์
UPDATE consultation_bookings SET status='requested' WHERE status='payment_pending';
ALTER TABLE consultation_bookings
  MODIFY status ENUM('payment_pending','requested','confirmed','completed','cancelled') NOT NULL DEFAULT 'requested';

CREATE TABLE IF NOT EXISTS consultation_payment_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL,
  charge_id VARCHAR(100) NOT NULL UNIQUE,
  method ENUM('promptpay','card') NOT NULL,
  amount_satang INT UNSIGNED NOT NULL,
  status ENUM('pending','successful','failed','expired','reversed','duplicate') NOT NULL DEFAULT 'pending',
  authorize_uri VARCHAR(500) NULL,
  qr_uri VARCHAR(500) NULL,
  expires_at DATETIME NULL,
  failure_message VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_consult_payment_booking (booking_id, status),
  CONSTRAINT fk_consult_payment_booking FOREIGN KEY (booking_id) REFERENCES consultation_bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;
