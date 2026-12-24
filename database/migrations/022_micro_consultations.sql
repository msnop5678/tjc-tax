-- การจองปรึกษาด่วนแบบรายครั้ง
CREATE TABLE IF NOT EXISTS consultation_offers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  accountant_id BIGINT UNSIGNED NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  price_satang INT UNSIGNED NOT NULL DEFAULT 39000,
  topics VARCHAR(500) NULL,
  intro TEXT NULL,
  meeting_note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_consult_offer_live (is_active, price_satang),
  CONSTRAINT fk_consult_offer_acc FOREIGN KEY (accountant_id) REFERENCES accountant_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS consultation_bookings (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  offer_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  scheduled_at DATETIME NOT NULL,
  duration_minutes SMALLINT UNSIGNED NOT NULL,
  price_satang INT UNSIGNED NOT NULL,
  topic VARCHAR(150) NOT NULL,
  question TEXT NOT NULL,
  contact_phone VARCHAR(30) NULL,
  status ENUM('payment_pending','requested','confirmed','completed','cancelled') NOT NULL DEFAULT 'payment_pending',
  meeting_url VARCHAR(500) NULL,
  provider_note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_consult_booking_customer (customer_id, scheduled_at),
  INDEX idx_consult_booking_offer (offer_id, scheduled_at),
  UNIQUE KEY uq_consult_booking_slot (offer_id, scheduled_at),
  CONSTRAINT fk_consult_booking_offer FOREIGN KEY (offer_id) REFERENCES consultation_offers(id) ON DELETE CASCADE,
  CONSTRAINT fk_consult_booking_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
