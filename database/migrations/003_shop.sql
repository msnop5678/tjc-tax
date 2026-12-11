-- ร้านขายไฟล์บัญชี
ALTER TABLE product_files
  ADD COLUMN IF NOT EXISTS mime   VARCHAR(100) NULL AFTER size_bytes,
  ADD COLUMN IF NOT EXISTS sha256 CHAR(64) NULL AFTER mime;

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS submitted_at DATETIME NULL AFTER reject_reason,
  ADD COLUMN IF NOT EXISTS approved_at  DATETIME NULL AFTER submitted_at,
  ADD INDEX IF NOT EXISTS idx_prod_status_sales (status, sales_count);
