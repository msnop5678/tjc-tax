-- ระบบโอนรายได้ให้ผู้ขาย + หนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ)

-- ข้อมูลผู้ขายที่ต้องใช้ใน 50 ทวิ
ALTER TABLE seller_accounts
  ADD COLUMN IF NOT EXISTS entity_type ENUM('individual','company') NOT NULL DEFAULT 'individual' AFTER legal_name,
  ADD COLUMN IF NOT EXISTS address VARCHAR(500) NULL AFTER tax_id;

CREATE TABLE IF NOT EXISTS payout_batches (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cutoff_at   DATETIME NOT NULL,                  -- รวมยอดที่ชำระก่อนเวลานี้ (หลังหักระยะคุ้มครอง)
  status      ENUM('processing','completed') NOT NULL DEFAULT 'processing',
  created_by  BIGINT UNSIGNED NULL,
  note        VARCHAR(500) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pb_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- เก็บข้อมูลผู้รับเงิน ณ ตอนสร้างรอบ (ถ้าผู้ขายแก้บัญชีภายหลัง เอกสารเดิมไม่เปลี่ยน)
ALTER TABLE payouts
  ADD COLUMN IF NOT EXISTS batch_id      BIGINT UNSIGNED NULL AFTER id,
  ADD COLUMN IF NOT EXISTS item_count    INT UNSIGNED NOT NULL DEFAULT 0 AFTER period_end,
  ADD COLUMN IF NOT EXISTS wht_rate      DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER gross_satang,
  ADD COLUMN IF NOT EXISTS entity_type   ENUM('individual','company') NOT NULL DEFAULT 'individual',
  ADD COLUMN IF NOT EXISTS legal_name    VARCHAR(200) NULL,
  ADD COLUMN IF NOT EXISTS tax_id        VARCHAR(13) NULL,
  ADD COLUMN IF NOT EXISTS address       VARCHAR(500) NULL,
  ADD COLUMN IF NOT EXISTS bank_code     VARCHAR(10) NULL,
  ADD COLUMN IF NOT EXISTS bank_account  VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS wht_doc_no    VARCHAR(30) NULL UNIQUE,
  ADD COLUMN IF NOT EXISTS failure_reason VARCHAR(500) NULL,
  ADD COLUMN IF NOT EXISTS created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD INDEX IF NOT EXISTS idx_po_batch (batch_id),
  ADD INDEX IF NOT EXISTS idx_po_seller_status (seller_id, status);

ALTER TABLE payouts ADD CONSTRAINT fk_po_batch FOREIGN KEY IF NOT EXISTS (batch_id) REFERENCES payout_batches(id);

-- คืนเงินลูกค้ากรณีจ่ายซ้ำ: ปิดแจ้งเตือนเมื่อแอดมินคืนเงินแล้ว
-- (payment_attempts.status เป็น VARCHAR อยู่แล้ว เพิ่มค่า 'refunded' ได้เลย)
