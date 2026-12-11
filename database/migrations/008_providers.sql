-- ผู้ให้บริการ (นักบัญชี / ฟรีแลนซ์ / หางานฟูลไทม์)
-- ใครจะลงประกาศหรือลงขายไฟล์ ต้องกรอกข้อมูลยืนยันตัวตนนี้ก่อน

-- ที่อยู่ไทย: ตำบล / อำเภอ / จังหวัด / รหัสไปรษณีย์ (นำเข้าด้วย php tools/import-th-address.php)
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
