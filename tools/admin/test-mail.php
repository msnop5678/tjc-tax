<?php
// ทดสอบการตั้งค่า SMTP: php tools/admin/test-mail.php you@example.com
// ส่งตรงผ่าน SMTP (ไม่เข้าคิว) และแสดงบทสนทนากับเซิร์ฟเวอร์ (ซ่อนรหัสผ่าน)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$to = $argv[1] ?? '';
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) exit("ใช้งาน: php tools/admin/test-mail.php <อีเมลปลายทาง>\n");
$cfg = $GLOBALS['config']['mail'];
if ($cfg['driver'] !== 'smtp') echo "หมายเหตุ: MAIL_DRIVER ตอนนี้คือ '{$cfg['driver']}' แต่สคริปต์นี้จะทดสอบส่งผ่าน SMTP โดยตรง\n";

[$subject, $html, $text] = Mail::render('welcome', ['toName' => 'ทดสอบระบบ']);
$smtp = new SmtpTransport($cfg['smtp']);
try {
    $smtp->send($cfg['from_email'], $cfg['from_name'], $to, '', '[ทดสอบ] ' . $subject, $html, $text);
    echo "ส่งสำเร็จ ตรวจสอบกล่องจดหมาย $to\n";
} catch (Throwable $ex) {
    echo "ส่งไม่สำเร็จ: " . $ex->getMessage() . "\n";
}
echo "\n" . implode("\n", $smtp->lastLog()) . "\n";
