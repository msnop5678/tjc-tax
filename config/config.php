<?php
// ค่าตั้งค่าระบบ
// คีย์ลับ (รหัส SMTP, คีย์ Opn) ห้ามเขียนในไฟล์นี้: ใส่ใน config/local.php (คัดลอกจาก local.example.php)
// หรือ environment variable
$config = [
    'app_name' => 'AccSpace',
    'base_url' => '',   // path ของเว็บ: '' = รากโดเมน / เว็บอยู่ในโฟลเดอร์ย่อย เช่น '/acct_market' ให้ตั้งใน local.php
    // โดเมนเต็มของเว็บ ใช้สร้างลิงก์ในอีเมล (ไม่มี / ท้าย)
    'site_url' => getenv('SITE_URL') ?: 'http://localhost',
    // true = แสดง error เต็มบนหน้าเว็บ (เครื่องพัฒนา) / false = แสดงหน้า 500 สุภาพ + บันทึกลง log (ระบบจริง)
    'debug' => getenv('APP_DEBUG') !== false ? getenv('APP_DEBUG') === '1' : true,
    // true = บังคับ https:// (เปิดเมื่อติดตั้ง SSL บนเซิร์ฟเวอร์จริงแล้ว) + ส่ง HSTS
    'force_https' => getenv('FORCE_HTTPS') === '1',
    // Content-Security-Policy: enforce (บังคับ) / report (แค่แจ้งใน console เบราว์เซอร์) / off
    'csp' => getenv('CSP_MODE') ?: 'enforce',
    // Google Analytics 4: ใส่ Measurement ID (G-XXXXXXXXXX) เพื่อเปิดใช้ — ว่าง = ไม่มี GA และไม่มีแบนเนอร์คุกกี้
    // GA จะโหลดเฉพาะหลังผู้ใช้กด "ยอมรับ" ในแบนเนอร์เท่านั้น (PDPA)
    'analytics' => [
        'ga_id' => getenv('GA_MEASUREMENT_ID') ?: '',
    ],
    'auth' => [
        // แอดมินต้องเปิดยืนยันตัวตน 2 ขั้น (แอป Authenticator) ก่อนเข้าหน้าแอดมิน
        // null = อัตโนมัติ: บังคับเมื่อ debug = false (ระบบจริง) / true, false = กำหนดเอง
        'admin_2fa_required' => getenv('ADMIN_2FA') !== false ? getenv('ADMIN_2FA') === '1' : null,
    ],
    'mail' => [
        // log  = ไม่ส่งจริง บันทึกไว้ดูในหน้าแอดมิน > อีเมล และไฟล์ storage/mail/*.eml (ใช้ตอนพัฒนา)
        // smtp = ส่งจริงผ่าน Brevo (smtp-relay.brevo.com:587) — ใส่แค่ SMTP_USER/SMTP_PASS (ดู DEPLOY.md)
        'driver'           => getenv('MAIL_DRIVER') ?: 'log',
        'from_email'       => getenv('MAIL_FROM') ?: 'no-reply@acctmarket.local',
        'from_name'        => getenv('MAIL_FROM_NAME') ?: 'AccSpace',
        'send_immediately' => true,   // ส่งทันทีตอนเกิดเหตุการณ์ ถ้าไม่สำเร็จ tools/cron/send-mail.php จะลองใหม่
        'max_attempts'     => 5,
        'smtp' => [
            'host'       => getenv('SMTP_HOST') ?: 'smtp-relay.brevo.com',
            'port'       => (int) (getenv('SMTP_PORT') ?: 587),
            'encryption' => getenv('SMTP_ENCRYPTION') ?: 'tls',   // tls (587) | ssl (465) | none
            'username'   => getenv('SMTP_USER') ?: '',
            'password'   => getenv('SMTP_PASS') ?: '',
            'timeout'    => 15,
        ],
    ],
    'db' => [
        'host'    => getenv('DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('DB_PORT') ?: '3306',
        'name'    => getenv('DB_NAME') ?: 'acct_market',
        'user'    => getenv('DB_USER') ?: 'root',
        'pass'    => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],
    // สแกนมัลแวร์ไฟล์ที่ผู้ขายอัปโหลด (ClamAV ฟรี: https://www.clamav.net)
    //   none     = ไม่สแกน (ไฟล์แสดง "ยังไม่สแกน" ให้แอดมินตรวจเอง)
    //   clamd    = ส่งให้ clamd ทาง TCP (ติดตั้ง clamav-daemon แล้วเปิดพอร์ต 3310) — แนะนำ
    //   clamscan = เรียกโปรแกรม clamscan / clamdscan ทาง command line
    'scanner' => [
        'driver'       => getenv('SCANNER_DRIVER') ?: 'none',
        'clamd_host'   => getenv('CLAMD_HOST') ?: '127.0.0.1',
        'clamd_port'   => (int) (getenv('CLAMD_PORT') ?: 3310),
        'clamscan_bin' => getenv('CLAMSCAN_BIN') ?: 'clamdscan',
        'timeout'      => 60,
    ],
    'shop' => [
        // ไฟล์ที่ขาย เก็บนอกโฟลเดอร์ public เสมอ (ดาวน์โหลดผ่าน download.php เท่านั้น)
        'storage_dir'      => dirname(__DIR__) . '/storage/products',
        'max_file_mb'      => 20,
        'max_image_mb'     => 3,
        'max_images'       => 5,
        'allowed_files'    => ['xlsx', 'xlsm', 'xls', 'csv', 'docx', 'docm', 'doc', 'pdf', 'pptx', 'zip'],
        'macro_files'      => ['xlsm', 'xls', 'docm', 'doc'],   // ต้องให้แอดมินตรวจละเอียด
        'max_downloads'    => 10,
        'min_price'        => 0,       // บาท (0 = แจกฟรีได้)
        'min_paid_price'   => 20,      // บาท: Opn รับชำระขั้นต่ำ 20 บาทต่อรายการ
        'max_price'        => 50000,   // บาท
        'max_order_total'  => 150000,  // บาท: Opn รับชำระสูงสุด 150,000 บาทต่อรายการ
    ],
    'payment' => [
        // mock  = จำลอง สำหรับทดสอบในเครื่อง (ถ้า debug = false จะปิดรับชำระเงินแทน)
        // omise = Opn Payments (PromptPay + บัตร) ใช้คีย์ทดสอบ (pkey_test_/skey_test_) หรือคีย์จริง
        'provider' => getenv('PAYMENT_PROVIDER') ?: 'mock',
        'omise' => [
            'public_key' => getenv('OMISE_PUBLIC_KEY') ?: '',
            'secret_key' => getenv('OMISE_SECRET_KEY') ?: '',
            'api_base'   => getenv('OMISE_API_BASE') ?: 'https://api.omise.co',
            'js_url'     => 'https://cdn.omise.co/omise.js',
            'methods'    => ['promptpay', 'card'],
            'timeout'    => 20,
        ],
    ],
    'payout' => [
        // ยอดขายต้องผ่านระยะคุ้มครองผู้ซื้อก่อน (เผื่อคืนเงิน/ข้อพิพาท) จึงจะเข้ารอบโอน
        'hold_days'       => 14,
        'min_payout_baht' => 100,     // ยอดสะสมน้อยกว่านี้ ยกไปรอบหน้า
        // ภาษีหัก ณ ที่จ่าย: *** ให้ผู้ทำบัญชีของบริษัทยืนยันอัตราและประเภทเงินได้ก่อนใช้จริง ***
        'wht_rate'        => 3.0,     // %
        'wht_min_baht'    => 1000,    // หักเมื่อจ่ายครั้งละตั้งแต่จำนวนนี้ (0 = หักทุกครั้ง)
        'wht_income_row'  => 5,       // แถวประเภทเงินได้ในแบบ 50 ทวิ (1–6)
        'wht_income_desc' => 'ค่าบริการ',
    ],
    // ผู้มีหน้าที่หักภาษี ณ ที่จ่าย (แสดงในหนังสือรับรอง 50 ทวิ) — ใส่ค่าจริงใน config/local.php
    'company' => [
        'name'    => getenv('COMPANY_NAME') ?: '',
        'tax_id'  => getenv('COMPANY_TAX_ID') ?: '',
        'branch'  => 'สำนักงานใหญ่',
        'address' => getenv('COMPANY_ADDRESS') ?: '',
        'email'   => getenv('COMPANY_EMAIL') ?: '',   // ช่องทางติดต่อเรื่องข้อมูลส่วนบุคคล (หน้า privacy/terms)
        'signer'  => '',   // ชื่อผู้มีอำนาจลงนาม
        // จดทะเบียนภาษีมูลค่าเพิ่มแล้วหรือยัง: true = ออก "ใบกำกับภาษี/ใบเสร็จรับเงิน" แยก VAT 7% (ราคาสินค้ารวม VAT แล้ว)
        //                                        false = ออก "ใบเสร็จรับเงิน" อย่างเดียว
        'vat_registered' => getenv('COMPANY_VAT') === '1',
        'vat_rate'       => 7,
    ],
    // แจ้งเตือนเมื่อเว็บมี error (ทำงานเฉพาะ debug = false) — บันทึกที่ storage/logs/errors-YYYY-MM.log เสมอ
    'alerts' => [
        // อีเมลผู้รับ (คั่นด้วย ,) ว่าง = ส่งถึงแอดมินทุกคน
        'email'            => getenv('ALERT_EMAIL') ?: '',
        // error เดิม (ไฟล์+บรรทัดเดียวกัน) แจ้งซ้ำได้ทุกกี่นาที / รวมทุกเรื่องไม่เกินกี่ฉบับต่อชั่วโมง
        'repeat_minutes'   => 60,
        'max_per_hour'     => 10,
        // health.php: ถือว่ามีปัญหาเมื่ออีเมลค้างคิวนานเกินกี่นาที (cron send-mail ไม่ทำงาน)
        'mail_stuck_minutes' => 30,
    ],
];

// ค่าเฉพาะเครื่อง (ไม่ต้องแชร์/ไม่ commit) ทับค่าด้านบน
if (is_file(__DIR__ . '/local.php')) {
    $config = array_replace_recursive($config, require __DIR__ . '/local.php');
}
// ชุดทดสอบอัตโนมัติกำลังรัน (tests/support/lib-http.php สร้างไฟล์นี้) → เก็บอีเมลเป็นไฟล์ ไม่ส่งจริงไปที่อีเมลปลอม
$testFlag = __DIR__ . '/../storage/testing.flag';
if (is_file($testFlag) && time() - (int) filemtime($testFlag) < 1800) {
    $config['mail']['driver'] = 'log';
}
return $config;
