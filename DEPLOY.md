# คู่มือติดตั้งและขึ้นระบบจริง (AcctMarket)

ระบบนี้เป็น PHP ล้วน ไม่มี framework และไม่ต้อง build ใช้ MariaDB หรือ MySQL เป็นฐานข้อมูล

---

## 1. สิ่งที่ต้องมี

| รายการ | เวอร์ชัน / หมายเหตุ |
|---|---|
| PHP | 8.1 ขึ้นไป (ทดสอบแล้วกับ 8.5) ต้องมี extension: `pdo_mysql`, `mbstring`, `gd` (ต้องรองรับ FreeType), `curl`, `openssl`, `fileinfo`, `zlib`, `phar` |
| ฐานข้อมูล | MariaDB 10.6 ขึ้นไป (ทดสอบแล้วกับ 10.11) หรือ MySQL 8 |
| เว็บเซิร์ฟเวอร์ | Apache ที่เปิด `mod_rewrite` และ `AllowOverride All` เพื่อให้ `public/.htaccess` ทำงาน |
| SSL | ต้องมีก่อนเปิดรับเงินจริง (ใช้ Let's Encrypt ได้ฟรี) |
| ClamAV | ไม่บังคับ แต่แนะนำ ใช้สแกนไวรัสไฟล์ที่ผู้ขายอัปโหลด (ดูข้อ 6) |

## 2. โครงสร้างโฟลเดอร์

```
public/      ← ตั้งให้เป็น document root ของโดเมน (มีแค่โฟลเดอร์นี้ที่เปิดให้เข้าถึงจากเว็บ)
src/         โค้ดระบบ
config/      config.php (ค่าตั้งต้น) + local.php (ค่าจริงและคีย์ลับ ต้องสร้างเอง ห้ามขึ้น Git)
database/    schema.sql, seed.sql, migrations/, data/
storage/     ไฟล์สินค้าที่ขาย, อีเมล, ไฟล์สำรอง ← PHP ต้องเขียนได้ และต้องอยู่นอก public
tools/       สคริปต์สำหรับรันจาก command line
tests/       ชุดทดสอบ
```

PHP ต้องเขียนโฟลเดอร์ `storage/` และ `public/uploads/` ได้ ส่วนโฟลเดอร์อื่นตั้งเป็นอ่านอย่างเดียวได้

> ถ้าเว็บอยู่ที่รากโดเมน (เช่น `https://www.example.com/`) ให้ตั้ง `base_url` เป็น `''`
> ระบบสร้าง `robots.txt` และ `sitemap.xml` ไว้ที่ราก `public/` เครื่องมือค้นหาจึงจะเจอไฟล์เหล่านี้ก็ต่อเมื่อเว็บอยู่ที่รากโดเมนเท่านั้น

## 3. ติดตั้งฐานข้อมูล (ครั้งแรก)

ลำดับนี้ทดสอบแล้วบนฐานข้อมูลเปล่า ได้ตารางครบ 36 ตาราง

```bash
mysql -u root -e "CREATE DATABASE acct_market CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root --default-character-set=utf8mb4 acct_market < database/schema.sql      # โครงสร้างทั้งหมด (รวม migration 002–016 แล้ว)
mysql -u root --default-character-set=utf8mb4 acct_market < database/seed.sql        # ข้อมูลตั้งต้น + อัตราภาษีปี 2568
mysql -u root --default-character-set=utf8mb4 acct_market < database/migrations/010_tax_2569.sql
mysql -u root --default-character-set=utf8mb4 acct_market < database/migrations/011_tax_2569_more.sql
php tools/import-th-address.php                       # ตำบล/อำเภอ/จังหวัด/รหัสไปรษณีย์ 7,455 แถว
php tools/make-admin.php you@yourdomain.com           # สร้างบัญชีแอดมิน (ไม่ใส่รหัสผ่าน = สุ่มให้ และแสดงครั้งเดียว)
```

ควรสร้าง user ฐานข้อมูลแยกให้เว็บ ไม่ควรใช้ `root`:
```sql
CREATE USER 'acct'@'localhost' IDENTIFIED BY 'รหัสผ่านยาวๆ';
GRANT SELECT, INSERT, UPDATE, DELETE ON acct_market.* TO 'acct'@'localhost';
```

### อัปเดตฐานข้อมูลที่ใช้อยู่แล้ว
รันเฉพาะไฟล์ใน `database/migrations/` ที่ใหม่กว่าเวอร์ชันที่ติดตั้งไว้ โดยเรียงตามเลข **สำรองข้อมูลก่อนทุกครั้ง** (ดูข้อ 5)
migration ส่วนใหญ่ใช้ `IF NOT EXISTS` จึงรันซ้ำได้โดยไม่เสียหาย

## 4. ตั้งค่า `config/local.php`

คัดลอก `config/local.example.php` ไปเป็น `config/local.php` แล้วใส่ค่าจริง (จะใช้ environment variable แทนก็ได้ ชื่อตัวแปรอยู่ในวงเล็บ)

| ค่า | ใช้ทำอะไร |
|---|---|
| `site_url` (`SITE_URL`) | โดเมนเต็ม เช่น `https://www.example.com` ใช้สร้างลิงก์ในอีเมลและ sitemap |
| `base_url` | path ของเว็บ (`''` = รากโดเมน) |
| `db.*` (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) | การเชื่อมต่อฐานข้อมูล |
| `debug` (`APP_DEBUG`) | **ระบบจริงต้องเป็น `false`** ถ้าเป็น `false` ผู้ใช้จะเห็นหน้า 500 แทนรายละเอียด error ส่วนรายละเอียดจะถูกบันทึกลง error log |
| `force_https` (`FORCE_HTTPS`) | `true` หลังติดตั้ง SSL แล้ว (บังคับ https และส่ง HSTS) |
| `auth.register_with_email` | **ระบบจริงต้องเป็น `true`** (สมัครด้วยอีเมลและต้องยืนยันอีเมล) |
| `payment.*` (`PAYMENT_PROVIDER=omise`, `OMISE_PUBLIC_KEY`, `OMISE_SECRET_KEY`) | Opn Payments เริ่มจากคีย์ `_test_` ก่อน แล้วค่อยเปลี่ยนเป็นคีย์จริง |
| `mail.*` (`MAIL_DRIVER=smtp`, `SMTP_*`, `MAIL_FROM`) | ส่งอีเมลจริง ถ้าเป็น `log` จะไม่ส่งออก แค่บันทึกไว้ดู |
| `company.*` (`COMPANY_NAME`, `COMPANY_TAX_ID`, `COMPANY_ADDRESS`, `COMPANY_EMAIL`, `COMPANY_VAT`) | หัวใบเสร็จ หัว 50 ทวิ และหน้านโยบาย `vat_registered=true` เมื่อจด VAT แล้ว (ใบเสร็จจะกลายเป็นใบกำกับภาษี) |
| `payout.*` | อัตราหัก ณ ที่จ่าย (`wht_rate`) และจำนวนวันกันเงินก่อนโอน (`hold_days`) **ต้องให้ผู้ทำบัญชียืนยันอัตรา** |
| `scanner.*` (`SCANNER_DRIVER`, `CLAMD_HOST`, `CLAMD_PORT`) | สแกนไวรัส ดูข้อ 6 |
| `analytics.ga_id` (`GA_MEASUREMENT_ID`) | Google Analytics (ไม่บังคับ) จะมีแบนเนอร์ขอความยินยอมคุกกี้ขึ้นให้เอง |

ทดสอบอีเมลหลังตั้งค่า: `php tools/test-mail.php you@yourdomain.com`

**Opn Webhook:** ไปที่ Opn Dashboard → Webhooks → ตั้ง URL เป็น `https://โดเมน/webhooks/omise.php` (ถ้า `base_url` ไม่ว่าง ให้ใส่ path นั้นนำหน้า `webhooks/`)

## 5. งานที่ต้องตั้งเวลาให้รันเอง

| งาน | ความถี่ | คำสั่ง |
|---|---|---|
| ส่งอีเมลที่ค้างหรือส่งไม่สำเร็จ | ทุก 1–5 นาที | `php tools/send-mail.php` |
| สำรองฐานข้อมูลและไฟล์ | ทุกวัน (เช่น ตี 3) | `php tools/backup.php --with-files` (เก็บไว้ 14 ชุด เปลี่ยนได้ด้วย `--keep=N`) |
| สแกนไวรัสไฟล์ทั้งหมดซ้ำ (เมื่อมี ClamAV) | ทุกวัน หลังอัปเดตฐานข้อมูลไวรัส | `php tools/scan-files.php --all` |

**Linux (crontab -e):**
```
*/2 * * * * php /var/www/acct/tools/send-mail.php
0 3 * * *   php /var/www/acct/tools/backup.php --with-files
30 4 * * *  php /var/www/acct/tools/scan-files.php --all
```
**Windows:** ใช้ Task Scheduler รัน `C:\xampp\php\php.exe "D:\path\tools\send-mail.php"` ตามความถี่ในตาราง

> ไฟล์สำรองอยู่ใน `storage/backups/` **ต้องคัดลอกออกไปเก็บนอกเครื่องด้วย** (Google Drive, S3 หรือเครื่องอื่น) ถ้าเซิร์ฟเวอร์เสีย ไฟล์สำรองที่อยู่ในเครื่องเดียวกันจะหายไปด้วย
> กู้คืนฐานข้อมูล: `gunzip -c acct_market-YYYYMMDD-HHMMSS.sql.gz | mysql -u root acct_market`

## 6. สแกนไวรัสด้วย ClamAV (แนะนำ)

ถ้ายังไม่ติดตั้ง ไฟล์จะแสดงสถานะ "ยังไม่สแกน" ให้แอดมินเห็นตามจริง และระบบจะไม่ติดป้ายว่าไฟล์ "ปกติ" ให้เอง

**Ubuntu / Debian**
```bash
sudo apt install clamav clamav-daemon
sudo systemctl enable --now clamav-freshclam clamav-daemon
# เปิด TCP: แก้ /etc/clamav/clamd.conf → TCPSocket 3310 และ TCPAddr 127.0.0.1 แล้ว restart clamav-daemon
```
แล้วตั้งค่า `scanner.driver = 'clamd'` (หรือ `SCANNER_DRIVER=clamd`)

เมื่อตั้งค่าแล้ว ระบบจะทำงานดังนี้:
- สแกนทันทีตอนผู้ขายอัปโหลด ถ้าเจอไวรัส ระบบจะไม่รับไฟล์และแจ้งชื่อไวรัสให้ผู้ขายทราบ
- สแกนอีกรอบตอนแอดมินกดอนุมัติ ถ้าเจอไวรัส ระบบจะไม่ให้อนุมัติ
- ถ้า `scan-files.php` เจอไวรัสในสินค้าที่วางขายอยู่ ระบบจะซ่อนสินค้านั้นทันที ปิดการดาวน์โหลด และส่งอีเมลแจ้งแอดมิน

หลังติดตั้ง ให้รัน `php tools/scan-files.php` หนึ่งครั้ง เพื่อสแกนไฟล์เก่าที่ค้างสถานะ "ยังไม่สแกน"

## 7. รายการตรวจก่อนเปิดใช้จริง

- [ ] `debug = false`, `force_https = true`, `register_with_email = true`
- [ ] ใช้คีย์ Opn จริง และตั้ง webhook แล้ว ทดลองซื้อจริง 1 รายการ (พร้อมเพย์ 20 บาท) แล้วคืนเงิน
- [ ] ส่งอีเมลจริงได้ (`tools/test-mail.php`) และอีเมลไม่ตกไปอยู่ในสแปม
- [ ] ใส่ข้อมูลบริษัทครบ (เปิดหน้าใบเสร็จแล้วต้องไม่มีคำเตือนสีแดง) และตั้ง `vat_registered` ให้ตรงกับความจริง
- [ ] ผู้ทำบัญชียืนยันอัตราหัก ณ ที่จ่ายของผู้ขาย (`payout.wht_rate`) แล้ว
- [ ] ให้นักกฎหมายตรวจหน้า `privacy.php` และ `terms.php` แล้ว
- [ ] ลบข้อมูลตัวอย่าง: `php tools/seed-demo.php --remove`
- [ ] ตั้งเวลารันงานในข้อ 5 ครบ และทดลองกู้คืนจากไฟล์สำรองได้จริง 1 ครั้ง
- [ ] ส่ง `https://โดเมน/sitemap.xml` ใน Google Search Console
- [ ] (ถ้าใช้) ใส่ `GA_MEASUREMENT_ID` แล้วแบนเนอร์คุกกี้ขึ้น

## 8. ชุดทดสอบ

ต้องเปิด Apache และฐานข้อมูลไว้ และมีข้อมูลตัวอย่าง (`php tools/seed-demo.php`) **ให้รันบนเครื่องพัฒนาเท่านั้น ห้ามรันบนระบบจริง** เพราะชุดทดสอบจะสร้างและลบผู้ใช้ทดสอบเอง

```powershell
powershell -File tests\run-all.ps1
```
ชุดทดสอบเรื่องชำระเงินและสแกนไวรัสจะเปิดเว็บด้วย `php -S` ที่พอร์ต 8090 พร้อมเซิร์ฟเวอร์ปลอม (Opn และ clamd) เอง จึงไม่กระทบค่าที่ตั้งไว้ใน Apache
