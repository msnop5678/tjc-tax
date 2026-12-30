# คู่มือติดตั้งและขึ้นระบบจริง (TJC Tax)

ระบบนี้เป็น PHP ล้วน ไม่มี framework และไม่ต้อง build ใช้ MariaDB หรือ MySQL เป็นฐานข้อมูล

---

## 1. สิ่งที่ต้องมี

| รายการ | เวอร์ชัน / หมายเหตุ |
|---|---|
| PHP | 8.1 ขึ้นไป (ทดสอบแล้วกับ 8.5) ถ้ารับเงินจริงต้องเป็น 8.2.35, 8.3.36, 8.4.27 หรือ 8.5.12 ขึ้นไปในรุ่นนั้น ๆ เพราะรุ่นก่อนหน้ามีช่องโหว่และ 8.1 ไม่มีตัวแก้ ([ประกาศของ Omise](https://docs.omise.co/en/php-sec-update-oct-2026/international)) ต้องมี extension: `pdo_mysql`, `mbstring`, `gd` (ต้องรองรับ FreeType), `curl`, `openssl`, `fileinfo`, `zlib`, `phar` |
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
storage/     ไฟล์สินค้าที่ขาย, อีเมล, ไฟล์สำรอง, log error ← PHP ต้องเขียนได้ และต้องอยู่นอก public
tools/       สคริปต์สำหรับรันจาก command line: cron/ (งานตั้งเวลา), admin/, setup/ (ติดตั้งครั้งแรก), dev/ (เครื่องพัฒนาเท่านั้น)
tests/       ชุดทดสอบ
```

PHP ต้องเขียนโฟลเดอร์ `storage/` และ `public/uploads/` ได้ ส่วนโฟลเดอร์อื่นตั้งเป็นอ่านอย่างเดียวได้

> ค่าเริ่มต้นคือเว็บอยู่ที่รากโดเมน (เช่น `https://www.example.com/`) ถ้าอยู่ในโฟลเดอร์ย่อย ให้ตั้ง `base_url` เป็น path นั้น เช่น `'/acct_market'`
> ระบบสร้าง `robots.txt` และ `sitemap.xml` ไว้ที่ราก `public/` เครื่องมือค้นหาจึงจะเจอไฟล์เหล่านี้ก็ต่อเมื่อเว็บอยู่ที่รากโดเมนเท่านั้น

## 3. ติดตั้งฐานข้อมูล (ครั้งแรก)

ลำดับนี้ทดสอบแล้วบนฐานข้อมูลเปล่า ได้ตารางครบ 43 ตาราง

```bash
mysql -u root -e "CREATE DATABASE acct_market CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root --default-character-set=utf8mb4 acct_market < database/schema.sql      # โครงสร้างทั้งหมด (รวม migration 002–026 แล้ว)
mysql -u root --default-character-set=utf8mb4 acct_market < database/seed.sql        # ข้อมูลตั้งต้น + อัตราภาษีปี 2568
mysql -u root --default-character-set=utf8mb4 acct_market < database/migrations/010_tax_2569.sql
mysql -u root --default-character-set=utf8mb4 acct_market < database/migrations/011_tax_2569_more.sql
php tools/setup/import-th-address.php                       # ตำบล/อำเภอ/จังหวัด/รหัสไปรษณีย์ 7,455 แถว
php tools/admin/make-admin.php you@yourdomain.com           # สร้างบัญชีแอดมิน (ไม่ใส่รหัสผ่าน = สุ่มให้ และแสดงครั้งเดียว)
# storage/secret.key ถูกสร้างอัตโนมัติ (คีย์เข้ารหัสรหัสผ่านที่แอดมินตั้งให้) — สำรองไฟล์นี้ไว้ ถ้าหาย รหัสที่เก็บไว้จะเปิดดูไม่ได้
#   หรือกำหนดเองด้วย APP_KEY=<base64 32 ไบต์>  สร้างได้ด้วย: php -r "echo base64_encode(random_bytes(32));"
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
| `base_url` | path ของเว็บ (ค่าเริ่มต้น `''` = รากโดเมน) |
| `db.*` (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) | การเชื่อมต่อฐานข้อมูล |
| `debug` (`APP_DEBUG`) | **ระบบจริงต้องเป็น `false`** ถ้าเป็น `false` ผู้ใช้จะเห็นหน้า 500 แทนรายละเอียด error ส่วนรายละเอียดจะถูกบันทึกลง error log |
| `force_https` (`FORCE_HTTPS`) | `true` หลังติดตั้ง SSL แล้ว (บังคับ https และส่ง HSTS) |
| `payment.*` (`PAYMENT_PROVIDER=omise`, `OMISE_PUBLIC_KEY`, `OMISE_SECRET_KEY`) | Opn Payments เริ่มจากคีย์ `_test_` ก่อน แล้วค่อยเปลี่ยนเป็นคีย์จริง ถ้าไม่ตั้งค่าและ `debug = false` หน้าชำระเงินจะไม่รับเงิน (โหมดจำลองใช้ได้เฉพาะ `debug = true`) |
| `mail.*` (`MAIL_DRIVER=smtp`, `SMTP_*`, `MAIL_FROM`) | ส่งอีเมลจริง ถ้าเป็น `log` จะไม่ส่งออก แค่บันทึกไว้ดู |
| `company.*` (`COMPANY_NAME`, `COMPANY_TAX_ID`, `COMPANY_ADDRESS`, `COMPANY_EMAIL`, `COMPANY_VAT`) | หัวใบเสร็จ หัว 50 ทวิ และหน้านโยบาย `vat_registered=true` เมื่อจด VAT แล้ว (ใบเสร็จจะกลายเป็นใบกำกับภาษี) |
| `payout.*` | อัตราหัก ณ ที่จ่าย (`wht_rate`) และจำนวนวันกันเงินก่อนโอน (`hold_days`) **ต้องให้ผู้ทำบัญชียืนยันอัตรา** |
| `scanner.*` (`SCANNER_DRIVER`, `CLAMD_HOST`, `CLAMD_PORT`) | สแกนไวรัส ดูข้อ 6 |
| `csp` (`CSP_MODE`) | Content-Security-Policy: `enforce` (ค่าเริ่มต้น) / `report` / `off` ถ้าเพิ่มบริการภายนอกที่โหลดสคริปต์หรือ iframe (เช่น แชต, แผนที่) ต้องเพิ่มโดเมนนั้นใน `csp_header()` ใน `src/helpers.php` ไม่อย่างนั้นเบราว์เซอร์จะบล็อก ดูสิ่งที่ถูกบล็อกได้ที่ `storage/logs/csp-YYYY-MM.log` |
| `alerts.email` (`ALERT_EMAIL`) | อีเมลที่รับแจ้งเตือนเมื่อเว็บมี error (คั่นหลายอีเมลด้วย `,`) ถ้าว่าง ระบบจะส่งถึงแอดมินทุกคน ดูข้อ 7 |
| `auth.admin_2fa_required` (`ADMIN_2FA`) | บังคับแอดมินใช้ยืนยันตัวตน 2 ขั้น ค่าเริ่มต้นจะเปิดเองเมื่อ `debug = false` **ไม่ควรปิด** |
| `analytics.ga_id` (`GA_MEASUREMENT_ID`) | Google Analytics (ไม่บังคับ) จะมีแบนเนอร์ขอความยินยอมคุกกี้ขึ้นให้เอง |

ทดสอบอีเมลหลังตั้งค่า: `php tools/admin/test-mail.php you@yourdomain.com`

### ส่งอีเมลจริง (รหัส OTP สมัครสมาชิก / ยืนยัน 2 ขั้น / เปลี่ยนอีเมล)
ระบบส่งรหัส OTP **ทางอีเมลเท่านั้น** (ไม่มี SMS — ไม่มีค่าใช้จ่ายต่อข้อความ) ถ้าส่งอีเมลไม่ได้ จะสมัครสมาชิกและเข้าหลังบ้านไม่ได้

ใช้ **Brevo** เป็นผู้ส่งอีเมลเพียงเจ้าเดียว (แผนฟรีราว 300 ฉบับ/วัน)

1. app.brevo.com › **SMTP & API › SMTP** → จดค่า **Login** (`xxxx@smtp-brevo.com`) แล้วกด **Generate SMTP key** (ขึ้นต้น `xsmtpsib-` แสดงครั้งเดียว)
2. ตั้งค่าบนเซิร์ฟเวอร์: `MAIL_DRIVER=smtp` `SMTP_USER=<Login>` `SMTP_PASS=<SMTP key>` `MAIL_FROM=no-reply@โดเมน` (host/port ตั้งเป็น Brevo ไว้แล้ว)
3. Brevo › **Senders, domains, IPs** → เพิ่มโดเมน แล้วใส่ระเบียน DNS ที่ Brevo ให้มา: **SPF**, **DKIM** และ **DMARC** (เช่น `v=DMARC1; p=none; rua=mailto:dmarc@โดเมน`) — ไม่ตั้ง อีเมล OTP มักตกสแปม
4. ทดสอบด้วยคำสั่งด้านบน — โหมด `log` (เครื่องพัฒนา) จะแสดงรหัส OTP บนหน้าจอแทนการส่งจริง
5. ผู้ใช้เพิ่มขึ้นจนใกล้ 300 ฉบับ/วัน → อัปเกรดแผนใน Brevo (Usage and plan) ได้เลย ไม่ต้องแก้โค้ดหรือค่าตั้ง

**Opn Webhook:** ไปที่ Opn Dashboard → Webhooks → ตั้ง URL เป็น `https://โดเมน/webhooks/omise.php` (ถ้า `base_url` ไม่ว่าง ให้ใส่ path นั้นนำหน้า `webhooks/`) ตั้งแยกกันระหว่างโหมดทดสอบกับโหมดจริง และต้องเป็น HTTPS

Opn ไม่รับประกันว่าจะส่ง webhook ซ้ำ และไม่ส่งผลของบัตรที่ไม่ผ่าน OTP จึง**ต้องตั้ง `sync-payments.php` ในข้อ 5 ด้วย** ไม่อย่างนั้นอาจมีลูกค้าที่จ่ายแล้วแต่คำสั่งซื้อค้าง

ก่อนเปิดรับเงิน ให้ส่งอีเมลถึง support@omise.co เพื่อขอเปิด PromptPay และ 3-D Secure (OTP) ให้บัญชี

## 5. งานที่ต้องตั้งเวลาให้รันเอง

| งาน | ความถี่ |
|---|---|
| ส่งอีเมลที่ค้างหรือส่งไม่สำเร็จ | ทุก 1–5 นาที |
| เทียบการชำระเงินกับ Opn (จ่ายแล้วแต่ผลมาไม่ถึง) | ทุก 5 นาที |
| สำรองฐานข้อมูลและไฟล์ (เก็บไว้ 14 ชุด เปลี่ยนได้ด้วย `--keep=N`) | ทุกวัน (เช่น ตี 3) |
| สแกนไวรัสไฟล์ทั้งหมดซ้ำ (เมื่อมี ClamAV) | ทุกวัน หลังอัปเดตฐานข้อมูลไวรัส |

**Linux (crontab -e):**
```
*/2 * * * * php /var/www/acct/tools/cron/send-mail.php
*/5 * * * * php /var/www/acct/tools/cron/sync-payments.php
0 3 * * *   php /var/www/acct/tools/cron/backup.php --with-files
30 4 * * *  php /var/www/acct/tools/cron/scan-files.php --all
```
**Windows:** ใช้ Task Scheduler รัน `C:\xampp\php\php.exe "D:\path\tools\cron\send-mail.php"` ตามความถี่ในตาราง ส่วนอีก 3 งานเปลี่ยนชื่อไฟล์และตัวเลือกตามตัวอย่าง Linux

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

หลังติดตั้ง ให้รัน `php tools/cron/scan-files.php` หนึ่งครั้ง เพื่อสแกนไฟล์เก่าที่ค้างสถานะ "ยังไม่สแกน"

## 7. ความปลอดภัยของแอดมิน และการเฝ้าดูระบบ

### ยืนยันตัวตน 2 ขั้น (บังคับสำหรับแอดมิน)
- ยืนยันตัวตน 2 ขั้นใช้**รหัส 6 หลักที่ส่งไปทางอีเมลที่ใช้ล็อกอิน** (อายุ 10 นาที ใช้ครั้งเดียว ผิด 5 ครั้งต้องขอใหม่) ส่งทันทีไม่ผ่านคิว จึง**ต้องตั้ง SMTP ให้ใช้งานได้ก่อน** เมื่อ `debug = false` แอดมิน/ทีมงานถูกบังคับใช้เมื่อเข้าสู่ระบบจากเครื่องใหม่ (เครื่องที่กรอกรหัสแล้วจดจำไว้ 30 วัน — เปลี่ยนรหัสผ่านแล้วต้องกรอกใหม่ทุกเครื่อง) บัญชีแอดมินจึงต้องมีอีเมลจริง (ผู้ใช้ทั่วไปเปิดเองได้ที่ **บัญชีของฉัน → ยืนยันตัวตน 2 ขั้น**)
- **ผู้ใช้เข้าอีเมลตัวเองไม่ได้** ให้รัน `php tools/admin/reset-2fa.php <อีเมล>` บนเซิร์ฟเวอร์เพื่อปิด 2 ขั้น (แอดมินที่ถูกบังคับปิดไม่ได้ ต้องแก้อีเมลในฐานข้อมูลแทน) ระบบจะส่งอีเมลแจ้งเจ้าของบัญชีและบันทึกไว้ทุกครั้ง

### บันทึกการกระทำของแอดมิน
ดูได้ที่ **หลังบ้าน → ระบบ → บันทึกการกระทำแอดมิน** ระบบบันทึกเรื่องต่อไปนี้ พร้อมเวลา, IP และข้อมูลที่แอดมินกรอก (ยกเว้นรหัสผ่าน)
- ทุกคำสั่งในหน้าแอดมิน (อนุมัติสินค้า, โอนเงิน, คืนเงิน ฯลฯ)
- การดาวน์โหลดไฟล์โอนเงินและไฟล์ ภ.ง.ด.
- การเข้าสู่ระบบของแอดมิน

### แจ้งเตือนเมื่อเว็บมีปัญหา
- **error ในเว็บ** (ผู้ใช้เห็นหน้า "ระบบขัดข้อง" พร้อมรหัสอ้างอิง 8 ตัว): ระบบบันทึกรายละเอียดเต็มลง `storage/logs/errors-YYYY-MM.log` และส่งอีเมลหา `ALERT_EMAIL` error เดิมแจ้งซ้ำไม่เกินชั่วโมงละ 1 ครั้ง และรวมไม่เกิน 10 ฉบับต่อชั่วโมง ถ้าฐานข้อมูลล่ม ระบบจะส่งอีเมลตรงโดยไม่ผ่านคิว สคริปต์ที่ตั้งเวลารันไว้ (ข้อ 5) ถ้าล้มก็แจ้งแบบเดียวกัน
- **เว็บล่ม / cron หยุด:** สมัคร [UptimeRobot](https://uptimerobot.com) (ใช้ฟรีได้) แล้วสร้าง monitor แบบ HTTP(s) ให้ตรวจ `https://โดเมน/health.php` ทุก 5 นาที โดยตั้งให้แจ้งเตือนทางอีเมลหรือ LINE
  - ปกติจะตอบ `200 OK`
  - ถ้ามีปัญหาจะตอบ `503 FAIL: ...` พร้อมรหัสปัญหา:
    - `db` = ฐานข้อมูลล่ม
    - `mail_queue` = อีเมลค้างคิวเกิน 30 นาที (cron `send-mail.php` ไม่ทำงาน)
    - `storage` = เขียนไฟล์ไม่ได้
    - `disk` = พื้นที่ดิสก์เหลือน้อยกว่า 500 MB
- ทดสอบว่าอีเมลแจ้งเตือนส่งถึงจริง: ตั้ง `ALERT_EMAIL` แล้วรัน `php tools/admin/test-mail.php <อีเมลนั้น>`

## 8. รายการตรวจก่อนเปิดใช้จริง

- [ ] `debug = false`, `force_https = true`
- [ ] ใช้คีย์ Opn จริง และตั้ง webhook แล้ว ทดลองซื้อจริง 1 รายการ (พร้อมเพย์ 20 บาท) แล้วคืนเงิน และทดลองจ่ายด้วยบัตรให้หน้าต่างกรอกบัตรเปิดได้ (ตรวจว่า `storage/logs/csp-*.log` ไม่มีรายการใหม่)
- [ ] ถ้าใช้ Cloudflare: ตั้ง SSL/TLS เป็น **Full (strict)** (ระบบอ่าน `X-Forwarded-Proto` / `CF-Visitor` เพื่อตั้งคุกกี้ Secure ให้เอง)
- [ ] ส่งอีเมลจริงได้ (`tools/admin/test-mail.php`) และอีเมลไม่ตกไปอยู่ในสแปม
- [ ] แอดมินทุกคนเปิดยืนยันตัวตน 2 ขั้นแล้ว (หน้าบันทึกการกระทำแอดมินต้องไม่มีคำเตือนสีแดง)
- [ ] ตั้ง `ALERT_EMAIL` และ monitor `health.php` ใน UptimeRobot แล้ว
- [ ] อัปโหลดโค้ดจาก Git (`git clone` / `git pull`) โดยไม่มี `config/local.php` อยู่ใน repository
- [ ] ใส่ข้อมูลบริษัทครบ (เปิดหน้าใบเสร็จแล้วต้องไม่มีคำเตือนสีแดง) และตั้ง `vat_registered` ให้ตรงกับความจริง
- [ ] ผู้ทำบัญชียืนยันอัตราหัก ณ ที่จ่ายของผู้ขาย (`payout.wht_rate`) แล้ว
- [ ] ให้นักกฎหมายตรวจหน้า `privacy.php` และ `terms.php` แล้ว
- [ ] ลบข้อมูลตัวอย่าง: `php tools/dev/seed-demo.php --remove`
- [ ] ตั้งเวลารันงานในข้อ 5 ครบ และทดลองกู้คืนจากไฟล์สำรองได้จริง 1 ครั้ง
- [ ] ส่ง `https://โดเมน/sitemap.xml` ใน Google Search Console
- [ ] (ถ้าใช้) ใส่ `GA_MEASUREMENT_ID` แล้วแบนเนอร์คุกกี้ขึ้น

## 9. ชุดทดสอบ

ต้องเปิด Apache และฐานข้อมูลไว้ และมีข้อมูลตัวอย่าง (`php tools/dev/seed-demo.php`) **ให้รันบนเครื่องพัฒนาเท่านั้น ห้ามรันบนระบบจริง** เพราะชุดทดสอบจะสร้างและลบผู้ใช้ทดสอบเอง

```powershell
powershell -File tests\run-all.ps1
```
ชุดทดสอบเรื่องชำระเงินและสแกนไวรัสจะเปิดเว็บด้วย `php -S` ที่พอร์ต 8090 พร้อมเซิร์ฟเวอร์ปลอม (Opn และ clamd) เอง จึงไม่กระทบค่าที่ตั้งไว้ใน Apache
