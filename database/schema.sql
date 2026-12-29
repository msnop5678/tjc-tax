-- =====================================================
-- acct_market : schema (MariaDB 10.11 / MySQL 8)
-- เงินทุกช่องที่ลงท้าย _satang เก็บเป็นสตางค์ (1 บาท = 100)
-- =====================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ================= 1. ผู้ใช้ =================
CREATE TABLE IF NOT EXISTS users (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(191) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name  VARCHAR(150) NOT NULL,
  phone         VARCHAR(30),
  role          ENUM('buyer','seller','accountant','admin') NOT NULL DEFAULT 'buyer',
  avatar_url    VARCHAR(500),
  email_verified_at DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS seller_accounts (
  user_id        BIGINT UNSIGNED PRIMARY KEY,
  legal_name     VARCHAR(200) NOT NULL,
  tax_id         VARCHAR(13)  NOT NULL,
  bank_code      VARCHAR(10)  NOT NULL,
  bank_account   VARCHAR(30)  NOT NULL,
  verified       TINYINT(1) NOT NULL DEFAULT 0,
  commission_pct DECIMAL(5,2) NOT NULL DEFAULT 20.00,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_seller_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ================= 2. ทำเนียบนักบัญชี =================
CREATE TABLE IF NOT EXISTS accountant_profiles (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      BIGINT UNSIGNED NOT NULL UNIQUE,
  office_name  VARCHAR(200) NOT NULL,
  slug         VARCHAR(200) NOT NULL UNIQUE,
  description  TEXT,
  province     VARCHAR(100) NOT NULL,
  district     VARCHAR(100),
  address      VARCHAR(500),
  phone        VARCHAR(30),
  line_id      VARCHAR(100),
  license_cpa  VARCHAR(30),
  license_ta   VARCHAR(30),
  plan         ENUM('free','pro','premium') NOT NULL DEFAULT 'free',
  plan_expires DATE NULL,
  is_verified  TINYINT(1) NOT NULL DEFAULT 0,
  rating_avg   DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_acc_province (province),
  INDEX idx_acc_rank (plan, is_verified, rating_avg),
  CONSTRAINT fk_acc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS services (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS accountant_services (
  accountant_id BIGINT UNSIGNED NOT NULL,
  service_id    INT UNSIGNED NOT NULL,
  price_from    INT UNSIGNED NULL,
  PRIMARY KEY (accountant_id, service_id),
  CONSTRAINT fk_as_acc FOREIGN KEY (accountant_id) REFERENCES accountant_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_as_srv FOREIGN KEY (service_id) REFERENCES services(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS leads (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  accountant_id BIGINT UNSIGNED NOT NULL,
  name          VARCHAR(150) NOT NULL,
  phone         VARCHAR(30),
  email         VARCHAR(191),
  message       TEXT,
  source        ENUM('directory','tax_calculator','other') NOT NULL DEFAULT 'directory',
  status        ENUM('new','contacted','closed') NOT NULL DEFAULT 'new',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_leads_acc (accountant_id, status),
  CONSTRAINT fk_lead_acc FOREIGN KEY (accountant_id) REFERENCES accountant_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ================= 2.1 ปรึกษาด่วนแบบรายครั้ง =================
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
  active_slot DATETIME AS (IF(status = 'cancelled', NULL, scheduled_at)) VIRTUAL,  -- NULL เมื่อยกเลิก ให้จองเวลานั้นใหม่ได้
  duration_minutes SMALLINT UNSIGNED NOT NULL,
  price_satang INT UNSIGNED NOT NULL,
  topic VARCHAR(150) NOT NULL,
  question TEXT NOT NULL,
  contact_phone VARCHAR(30) NULL,
  status ENUM('payment_pending','requested','confirmed','completed','cancelled') NOT NULL DEFAULT 'requested',
  meeting_url VARCHAR(500) NULL,
  provider_note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_consult_booking_customer (customer_id, scheduled_at),
  INDEX idx_consult_booking_offer (offer_id, scheduled_at),
  UNIQUE KEY uq_consult_booking_active (offer_id, active_slot),
  CONSTRAINT fk_consult_booking_offer FOREIGN KEY (offer_id) REFERENCES consultation_offers(id) ON DELETE CASCADE,
  CONSTRAINT fk_consult_booking_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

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

-- ================= 3. ตลาดขายไฟล์ =================
CREATE TABLE IF NOT EXISTS categories (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name      VARCHAR(150) NOT NULL,
  slug      VARCHAR(150) NOT NULL UNIQUE,
  parent_id INT UNSIGNED NULL,
  CONSTRAINT fk_cat_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  seller_id     BIGINT UNSIGNED NOT NULL,
  category_id   INT UNSIGNED NULL,
  title         VARCHAR(255) NOT NULL,
  slug          VARCHAR(255) NOT NULL UNIQUE,
  description   TEXT,
  price_satang  INT UNSIGNED NOT NULL,
  file_types    VARCHAR(100),                 -- เช่น 'xlsx,pdf'
  has_macro     TINYINT(1) NOT NULL DEFAULT 0,
  license_type  ENUM('single_business','multi_business','personal') NOT NULL DEFAULT 'single_business',
  status        ENUM('draft','pending','approved','rejected','hidden','suspended') NOT NULL DEFAULT 'draft',
  reject_reason VARCHAR(500),
  submitted_at  DATETIME NULL,
  approved_at   DATETIME NULL,
  sales_count   INT UNSIGNED NOT NULL DEFAULT 0,
  rating_avg    DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count  INT UNSIGNED NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_prod_cat_status (category_id, status),
  INDEX idx_prod_seller (seller_id),
  INDEX idx_prod_status_sales (status, sales_count),
  FULLTEXT INDEX ft_prod (title, description),
  CONSTRAINT fk_prod_seller FOREIGN KEY (seller_id) REFERENCES users(id),
  CONSTRAINT fk_prod_cat FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_files (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id   BIGINT UNSIGNED NOT NULL,
  storage_path VARCHAR(500) NOT NULL,          -- เก็บนอก public folder
  file_name    VARCHAR(255) NOT NULL,
  size_bytes   BIGINT UNSIGNED,
  mime         VARCHAR(100) NULL,
  sha256       CHAR(64) NULL,
  version      INT UNSIGNED NOT NULL DEFAULT 1,
  scan_status  ENUM('pending','clean','infected') NOT NULL DEFAULT 'pending',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pf_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_images (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  url        VARCHAR(500) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_pi_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_no        VARCHAR(30) NOT NULL UNIQUE,
  buyer_id        BIGINT UNSIGNED NOT NULL,
  total_satang    INT UNSIGNED NOT NULL,
  status          ENUM('pending','paid','failed','refunded','cancelled') NOT NULL DEFAULT 'pending',
  invoice_name    VARCHAR(200),
  invoice_tax_id  VARCHAR(13),
  invoice_address VARCHAR(500),
  paid_at         DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_orders_buyer (buyer_id),
  CONSTRAINT fk_order_buyer FOREIGN KEY (buyer_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id          BIGINT UNSIGNED NOT NULL,
  product_id        BIGINT UNSIGNED NOT NULL,
  seller_id         BIGINT UNSIGNED NOT NULL,
  price_satang      INT UNSIGNED NOT NULL,
  commission_satang INT UNSIGNED NOT NULL,
  seller_net_satang INT UNSIGNED NOT NULL,
  INDEX idx_oi_seller (seller_id),
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_prod FOREIGN KEY (product_id) REFERENCES products(id),
  CONSTRAINT fk_oi_seller FOREIGN KEY (seller_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id      BIGINT UNSIGNED NOT NULL,
  provider      VARCHAR(30) NOT NULL,          -- omise / 2c2p
  provider_ref  VARCHAR(100) UNIQUE,
  method        VARCHAR(30),                   -- promptpay / card / mobile_banking
  amount_satang INT UNSIGNED NOT NULL,
  status        VARCHAR(30) NOT NULL,
  raw_response  LONGTEXT,                      -- JSON จาก webhook
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pay_order FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS entitlements (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        BIGINT UNSIGNED NOT NULL,
  product_id     BIGINT UNSIGNED NOT NULL,
  order_item_id  BIGINT UNSIGNED NOT NULL,
  download_count INT UNSIGNED NOT NULL DEFAULT 0,
  max_downloads  INT UNSIGNED NOT NULL DEFAULT 10,
  last_download  DATETIME NULL,
  UNIQUE KEY uq_ent (user_id, product_id),
  CONSTRAINT fk_ent_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ent_prod FOREIGN KEY (product_id) REFERENCES products(id),
  CONSTRAINT fk_ent_oi FOREIGN KEY (order_item_id) REFERENCES order_items(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payouts (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  seller_id    BIGINT UNSIGNED NOT NULL,
  period_start DATE NOT NULL,
  period_end   DATE NOT NULL,
  gross_satang INT UNSIGNED NOT NULL,
  wht_satang   INT UNSIGNED NOT NULL DEFAULT 0,
  net_satang   INT UNSIGNED NOT NULL,
  status       ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
  transfer_ref VARCHAR(100),
  paid_at      DATETIME NULL,
  CONSTRAINT fk_po_seller FOREIGN KEY (seller_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payout_items (
  payout_id     BIGINT UNSIGNED NOT NULL,
  order_item_id BIGINT UNSIGNED NOT NULL UNIQUE,   -- กันโอนซ้ำ
  PRIMARY KEY (payout_id, order_item_id),
  CONSTRAINT fk_poi_po FOREIGN KEY (payout_id) REFERENCES payouts(id) ON DELETE CASCADE,
  CONSTRAINT fk_poi_oi FOREIGN KEY (order_item_id) REFERENCES order_items(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reviews (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NOT NULL,
  product_id    BIGINT UNSIGNED NULL,
  accountant_id BIGINT UNSIGNED NULL,
  rating        TINYINT UNSIGNED NOT NULL,
  comment       TEXT,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_review_acc (user_id, accountant_id),
  UNIQUE KEY uq_review_prod (user_id, product_id),
  CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT chk_review_target CHECK ((product_id IS NULL) <> (accountant_id IS NULL)),
  CONSTRAINT fk_rev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_acc FOREIGN KEY (accountant_id) REFERENCES accountant_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ================= 4. ภาษี =================
CREATE TABLE IF NOT EXISTS tax_years (
  year      SMALLINT UNSIGNED PRIMARY KEY,     -- ปีภาษี พ.ศ.
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  notes     VARCHAR(500)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tax_brackets (
  year       SMALLINT UNSIGNED NOT NULL,
  min_income BIGINT UNSIGNED NOT NULL,
  max_income BIGINT UNSIGNED NULL,             -- NULL = ไม่จำกัด
  rate_pct   DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (year, min_income),
  CONSTRAINT fk_tb_year FOREIGN KEY (year) REFERENCES tax_years(year) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tax_expense_rules (   -- หักค่าใช้จ่ายตามประเภทเงินได้
  year        SMALLINT UNSIGNED NOT NULL,
  income_type VARCHAR(20) NOT NULL,            -- '40(1-2)', '40(8)' ...
  label_th    VARCHAR(255) NOT NULL,
  pct         DECIMAL(5,2) NOT NULL,
  max_amount  BIGINT UNSIGNED NULL,
  PRIMARY KEY (year, income_type),
  CONSTRAINT fk_te_year FOREIGN KEY (year) REFERENCES tax_years(year) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tax_deduction_rules (
  year       SMALLINT UNSIGNED NOT NULL,
  code       VARCHAR(40) NOT NULL,
  label_th   VARCHAR(255) NOT NULL,
  max_amount BIGINT UNSIGNED NULL,             -- เพดานเป็นบาท
  max_pct    DECIMAL(5,2) NULL,                -- เพดาน % ของเงินได้
  pct_base   ENUM('income','salary') NOT NULL DEFAULT 'income', -- % คิดจากเงินได้ทั้งหมด หรือเฉพาะเงินเดือน
  per_unit   TINYINT(1) NOT NULL DEFAULT 0,    -- 1 = คิดต่อคน (บุตร, บิดามารดา)
  max_units  TINYINT UNSIGNED NULL,            -- จำนวนคนสูงสุด (บิดามารดา = 4)
  group_code VARCHAR(40) NULL,                 -- 'retirement' = เพดานรวม 500,000
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (year, code),
  CONSTRAINT fk_td_year FOREIGN KEY (year) REFERENCES tax_years(year) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tax_group_caps (      -- เพดานรวมของกลุ่มค่าลดหย่อน
  year       SMALLINT UNSIGNED NOT NULL,
  group_code VARCHAR(40) NOT NULL,
  label_th   VARCHAR(255) NOT NULL,
  max_amount BIGINT UNSIGNED NULL,
  max_pct    DECIMAL(5,2) NULL,                -- donation: % ของเงินได้หลังหักค่าใช้จ่ายและค่าลดหย่อน
  PRIMARY KEY (year, group_code),
  CONSTRAINT fk_tg_year FOREIGN KEY (year) REFERENCES tax_years(year) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tax_plans (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  year       SMALLINT UNSIGNED NOT NULL,
  name       VARCHAR(150) NOT NULL DEFAULT 'แผนของฉัน',
  input_json LONGTEXT NOT NULL,
  result_json LONGTEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_tp_year FOREIGN KEY (year) REFERENCES tax_years(year)
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ================= 5. อีเมล (ดู migrations/004_email.sql) =================
-- อีเมลแจ้งเตือน: กล่องจดหมายขาออก (queue) + ลืมรหัสผ่าน
CREATE TABLE IF NOT EXISTS email_outbox (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  to_email    VARCHAR(191) NOT NULL,
  to_name     VARCHAR(150) NULL,
  template    VARCHAR(50)  NOT NULL,
  subject     VARCHAR(255) NOT NULL,
  html        MEDIUMTEXT   NOT NULL,
  text_body   MEDIUMTEXT   NOT NULL,
  status      ENUM('queued','sending','sent','failed') NOT NULL DEFAULT 'queued',
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error  VARCHAR(500) NULL,
  send_after  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at     DATETIME NULL,
  INDEX idx_outbox_queue (status, send_after),
  INDEX idx_outbox_to (to_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,          -- เก็บ hash ไม่เก็บ token จริง
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pr_user (user_id),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ================= 6. รับชำระเงิน (ดู migrations/005_payments.sql) =================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- ===== 006_payouts.sql =====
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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


-- ===== 007_password_changed.sql =====
-- เวลาที่เปลี่ยนรหัสผ่านล่าสุด: session ที่เข้าสู่ระบบก่อนเวลานี้ (อุปกรณ์อื่น) จะถูกออกจากระบบอัตโนมัติ
ALTER TABLE users ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL AFTER password_hash;

-- ===== 008: ผู้ให้บริการ (ข้อมูลยืนยันตัวตน / ฟรีแลนซ์-ฟูลไทม์ / ตำแหน่ง) =====
-- ผู้ให้บริการ (นักบัญชี / ฟรีแลนซ์ / หางานฟูลไทม์)
-- ใครจะลงประกาศหรือลงขายไฟล์ ต้องกรอกข้อมูลยืนยันตัวตนนี้ก่อน

-- ที่อยู่ไทย: ตำบล / อำเภอ / จังหวัด / รหัสไปรษณีย์ (นำเข้าด้วย php tools/setup/import-th-address.php)
CREATE TABLE IF NOT EXISTS th_addresses (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subdistrict VARCHAR(100) NOT NULL,
  district    VARCHAR(100) NOT NULL,
  province    VARCHAR(100) NOT NULL,
  postcode    CHAR(5) NOT NULL,
  INDEX idx_th_postcode (postcode),
  INDEX idx_th_area (province, district)
) ENGINE=InnoDB;

-- ตำแหน่ง / งานที่ทำได้ในสายบัญชี (ใช้จับคู่กับคนที่กำลังตามหา)
CREATE TABLE IF NOT EXISTS positions (
  id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name  VARCHAR(150) NOT NULL UNIQUE,
  sort  INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT IGNORE INTO positions (name, sort) VALUES
  ('พนักงานบัญชีทั่วไป', 10),
  ('ผู้ทำบัญชี (บันทึกบัญชี / ปิดงบ)', 20),
  ('บัญชีลูกหนี้ / เจ้าหนี้', 30),
  ('เงินเดือน / ประกันสังคม', 40),
  ('ภาษีอากร (ภ.พ.30, ภ.ง.ด.1/3/53)', 50),
  ('บัญชีต้นทุน', 60),
  ('หัวหน้าบัญชี / ผู้จัดการบัญชี', 70),
  ('ผู้สอบบัญชีรับอนุญาต (CPA)', 80),
  ('ผู้สอบบัญชีภาษีอากร (TA)', 90),
  ('ผู้ตรวจสอบภายใน', 100),
  ('ที่ปรึกษาภาษี / วางแผนภาษี', 110),
  ('จดทะเบียนบริษัท / ห้างหุ้นส่วน', 120),
  ('วางระบบบัญชี / โปรแกรมบัญชี (Express, ERP)', 130);

CREATE TABLE IF NOT EXISTS provider_profiles (
  user_id      BIGINT UNSIGNED PRIMARY KEY,
  title        VARCHAR(20) NOT NULL,
  first_name   VARCHAR(100) NOT NULL,
  last_name    VARCHAR(100) NOT NULL,
  national_id  CHAR(13) NOT NULL UNIQUE,
  address_line VARCHAR(255) NOT NULL,
  subdistrict  VARCHAR(100) NOT NULL,
  district     VARCHAR(100) NOT NULL,
  province     VARCHAR(100) NOT NULL,
  postcode     CHAR(5) NOT NULL,
  work_type    ENUM('freelance','fulltime','both') NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pp_work (work_type),
  CONSTRAINT fk_pp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS provider_positions (
  user_id     BIGINT UNSIGNED NOT NULL,
  position_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, position_id),
  INDEX idx_ppos_pos (position_id),
  CONSTRAINT fk_ppos_user FOREIGN KEY (user_id) REFERENCES provider_profiles(user_id) ON DELETE CASCADE,
  CONSTRAINT fk_ppos_pos FOREIGN KEY (position_id) REFERENCES positions(id)
) ENGINE=InnoDB;

-- 009: ประวัติการเปลี่ยนสถานะสินค้า
CREATE TABLE IF NOT EXISTS product_events (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  BIGINT UNSIGNED NOT NULL,
  actor_id    BIGINT UNSIGNED NULL,              -- ใครทำ (NULL = ระบบ / ผู้ใช้ถูกลบแล้ว)
  actor_role  VARCHAR(20) NULL,                  -- บทบาทตอนทำ (admin / seller)
  action      VARCHAR(30) NOT NULL,              -- submit, approve, reject, suspend, reinstate, send_back, hide, show, edit
  from_status VARCHAR(20) NULL,
  to_status   VARCHAR(20) NULL,
  note        VARCHAR(500) NULL,                 -- เหตุผล
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pe_product (product_id, id),
  CONSTRAINT fk_pe_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_pe_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ===== 012_login_throttle_consent.sql =====
-- 012: จำกัดการเดารหัสผ่าน (นับใน DB ตาม IP และชื่อบัญชี) + บันทึกเวลาให้ความยินยอม PDPA

CREATE TABLE IF NOT EXISTS login_attempts (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip         VARCHAR(45)  NOT NULL,
  login      VARCHAR(191) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_la_ip (ip, created_at),
  INDEX idx_la_login (login, created_at)
) ENGINE=InnoDB;

ALTER TABLE users ADD COLUMN IF NOT EXISTS terms_accepted_at DATETIME NULL;
ALTER TABLE provider_profiles ADD COLUMN IF NOT EXISTS consent_at DATETIME NULL;


-- ===== 013_contact_messages.sql =====
-- 013: ข้อความจากฟอร์มติดต่อเรา (แอดมินดูที่ admin/messages.php)

CREATE TABLE IF NOT EXISTS contact_messages (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NULL,
  name       VARCHAR(150) NOT NULL,
  email      VARCHAR(191) NULL,
  phone      VARCHAR(30)  NULL,
  topic      VARCHAR(30)  NOT NULL,
  message    TEXT NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  status     ENUM('new','done') NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_cm_status (status, id),
  INDEX idx_cm_ip (ip, created_at),
  CONSTRAINT fk_cm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ===== 014_email_verify_account_delete.sql =====
-- 014: ยืนยันอีเมล + ลบบัญชี (PDPA)

CREATE TABLE IF NOT EXISTS email_verifications (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  email      VARCHAR(191) NOT NULL,              -- อีเมลที่ยืนยัน (ถ้าเปลี่ยนอีเมลภายหลัง ลิงก์เก่าใช้ไม่ได้)
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ev_user (user_id, created_at),
  CONSTRAINT fk_ev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- บัญชีที่ลบแล้ว: เก็บแถวไว้ (คำสั่งซื้อ/การโอนเงิน/เอกสารภาษีอ้างถึง) แต่ล้างข้อมูลส่วนตัวออก
ALTER TABLE users ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL;

-- บัญชีอีเมลที่มีอยู่ก่อนเปิดระบบยืนยันอีเมล ถือว่ายืนยันแล้ว (ไม่บล็อกผู้ใช้เดิม)
UPDATE users SET email_verified_at = created_at
WHERE email_verified_at IS NULL AND email NOT LIKE '%@noemail.invalid';

-- ===== 015_email_change.sql =====
-- 015: เปลี่ยน/เพิ่มอีเมล — แยก token ยืนยันอีเมลเดิม กับ token เปลี่ยนเป็นอีเมลใหม่

ALTER TABLE email_verifications ADD COLUMN IF NOT EXISTS purpose ENUM('verify','change') NOT NULL DEFAULT 'verify' AFTER email;

-- ===== 016_file_scan.sql =====
-- 016: ผลสแกนมัลแวร์ (ClamAV) ของไฟล์สินค้า

ALTER TABLE product_files ADD COLUMN IF NOT EXISTS scan_detail VARCHAR(255) NULL AFTER scan_status;
ALTER TABLE product_files ADD COLUMN IF NOT EXISTS scanned_at DATETIME NULL AFTER scan_detail;

-- เดิมระบบตั้ง 'clean' ให้ตอนแอดมินอนุมัติทั้งที่ไม่ได้สแกนจริง → คืนเป็น 'pending' ให้สแกนใหม่
UPDATE product_files SET scan_status = 'pending' WHERE scan_status = 'clean' AND scanned_at IS NULL;

-- 017: ยืนยันตัวตน 2 ขั้น (TOTP / แอป Authenticator) + บันทึกการกระทำของแอดมิน
SET NAMES utf8mb4;

ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) NULL AFTER password_changed_at;
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_enabled_at DATETIME NULL AFTER totp_secret;
-- ช่วงเวลา (30 วิ) ของรหัสที่ใช้ล่าสุด กันนำรหัสเดิมมาใช้ซ้ำ
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_last_step BIGINT NULL AFTER totp_enabled_at;

CREATE TABLE IF NOT EXISTS admin_audit_log (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id    BIGINT UNSIGNED NULL,
  page        VARCHAR(80)  NOT NULL,
  action      VARCHAR(60)  NOT NULL,
  target_id   VARCHAR(40)  NULL,
  detail      TEXT         NULL,
  ip          VARCHAR(45)  NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_admin (admin_id, id),
  KEY idx_audit_created (created_at),
  CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 018: ทีมงานหลังบ้าน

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

-- 019: เครื่องที่จดจำไว้ (ยืนยันตัวตน 2 ขั้น)

CREATE TABLE IF NOT EXISTS trusted_devices (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NOT NULL,
  selector      CHAR(24)     NOT NULL,
  token_hash    CHAR(64)     NOT NULL,
  label         VARCHAR(120) NOT NULL DEFAULT '',
  ip            VARCHAR(45)  NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at    DATETIME     NOT NULL,
  UNIQUE KEY uq_trusted_selector (selector),
  KEY idx_trusted_user (user_id),
  CONSTRAINT fk_trusted_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 020_phone_login.sql
ALTER TABLE users
  ADD COLUMN phone_login VARCHAR(16) NULL AFTER phone,
  ADD UNIQUE KEY uq_users_phone_login (phone_login);
-- 021: รหัสผ่านที่แอดมินตั้งให้ (เพิ่มผู้ใช้ทดสอบ / ตั้งรหัสใหม่) เก็บแบบเข้ารหัสถอดกลับได้ ให้แอดมินเปิดดูได้
-- ล้างเป็น NULL ทันทีเมื่อผู้ใช้ตั้งรหัสเอง (Auth::setPassword) — รหัสที่ผู้ใช้ตั้งเองยังเป็นแบบทางเดียว ดูไม่ได้
ALTER TABLE users ADD COLUMN IF NOT EXISTS admin_pw TEXT NULL AFTER password_hash;

-- 025: ตะกร้าสินค้าผูกกับบัญชี
CREATE TABLE IF NOT EXISTS cart_items (
  user_id     BIGINT UNSIGNED NOT NULL,
  product_id  BIGINT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, product_id),
  KEY idx_cart_product (product_id),
  CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cart_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 026: ไฟล์เวอร์ชันที่ทีมงานตรวจผ่านแล้ว (ผู้ซื้อดาวน์โหลดได้เฉพาะไฟล์ที่ approved_at ไม่ว่าง)
ALTER TABLE product_files ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL AFTER scanned_at;
