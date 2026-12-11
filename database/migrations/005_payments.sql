-- รับชำระเงินจริง (Opn Payments)
-- 1 คำสั่งซื้ออาจมีหลายครั้งที่พยายามจ่าย (เช่น QR หมดอายุแล้วสร้างใหม่ หรือเปลี่ยนไปจ่ายด้วยบัตร)
CREATE TABLE IF NOT EXISTS payment_attempts (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id        BIGINT UNSIGNED NOT NULL,
  provider        VARCHAR(30)  NOT NULL,
  charge_id       VARCHAR(100) NOT NULL UNIQUE,
  method          VARCHAR(30)  NOT NULL,          -- promptpay | card
  amount_satang   INT UNSIGNED NOT NULL,
  status          VARCHAR(20)  NOT NULL,          -- pending | successful | failed | expired | duplicate
  authorize_uri   VARCHAR(1000) NULL,             -- หน้า 3-D Secure ของบัตร
  qr_uri          VARCHAR(1000) NULL,             -- รูป QR PromptPay
  expires_at      DATETIME NULL,
  failure_message VARCHAR(500) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pa_order (order_id, status),
  CONSTRAINT fk_pa_order FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- webhook ที่ได้รับจากผู้ให้บริการ (เก็บไว้ตรวจสอบย้อนหลัง และกันประมวลผลซ้ำ)
CREATE TABLE IF NOT EXISTS payment_events (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider     VARCHAR(30)  NOT NULL,
  event_id     VARCHAR(100) NOT NULL,
  event_key    VARCHAR(60)  NULL,
  charge_id    VARCHAR(100) NULL,
  payload      MEDIUMTEXT   NOT NULL,
  note         VARCHAR(500) NULL,
  received_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pe_event (provider, event_id),
  INDEX idx_pe_charge (charge_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
