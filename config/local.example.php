<?php
// คัดลอกไฟล์นี้เป็น config/local.php แล้วใส่ค่าจริง
// local.php เก็บคีย์ลับ: ห้ามส่งให้คนอื่น ห้ามอัปโหลดขึ้น Git
return [
    // 'site_url' => 'https://www.yourdomain.com',
    // 'base_url' => '/acct_market',   // เฉพาะเมื่อเว็บอยู่ในโฟลเดอร์ย่อย (robots.txt / sitemap.xml ใช้ได้เฉพาะที่รากโดเมน)
    // 'debug' => false,            // ระบบจริง: ซ่อนรายละเอียด error แสดงหน้า 500 แทน
    // 'force_https' => true,       // หลังติดตั้ง SSL แล้ว
    // 'analytics' => ['ga_id' => 'G-XXXXXXXXXX'],   // analytics.google.com → Admin → Data streams
    // 'alerts' => ['email' => 'you@yourdomain.com'],  // รับแจ้งเตือนเมื่อเว็บมี error (ว่าง = แอดมินทุกคน)

    'payment' => [
        'provider' => 'omise',
        'omise' => [
            // Opn Dashboard → Keys (เริ่มจากคีย์ทดสอบ pkey_test_ / skey_test_ ก่อน)
            'public_key' => 'pkey_test_xxxxxxxxxxxxxxxxxxx',
            'secret_key' => 'skey_test_xxxxxxxxxxxxxxxxxxx',
        ],
    ],

    // ผู้หักภาษี ณ ที่จ่าย (หัวหนังสือรับรอง 50 ทวิ)
    'company' => [
        'name'    => 'บริษัท ตัวอย่าง จำกัด',
        'tax_id'  => '0000000000000',
        'branch'  => 'สำนักงานใหญ่',
        'address' => 'เลขที่ ... ถนน ... แขวง ... เขต ... กรุงเทพมหานคร 10xxx',
        'signer'  => 'ชื่อผู้มีอำนาจลงนาม',
        'email'   => 'contact@yourdomain.com',   // แสดงในหน้านโยบาย/ติดต่อเรา
        'vat_registered' => false,               // true เมื่อจด VAT แล้ว → ใบเสร็จกลายเป็นใบกำกับภาษี/ใบเสร็จรับเงิน
    ],

    // 'payout' => ['wht_rate' => 3.0, 'wht_min_baht' => 1000, 'hold_days' => 14],

    // ส่งอีเมลจริงผ่าน Brevo: Login/SMTP key จาก app.brevo.com › SMTP & API › SMTP
    // 'mail' => [
    //     'driver'     => 'smtp',
    //     'from_email' => 'no-reply@yourdomain.com',   // ต้องยืนยันใน Brevo › Senders
    //     'smtp' => [
    //         'host' => 'smtp-relay.brevo.com', 'port' => 587, 'encryption' => 'tls',
    //         'username' => 'xxxx@smtp-brevo.com', 'password' => 'xsmtpsib-...',
    //     ],
    // ],
];
