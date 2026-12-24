<?php
declare(strict_types=1);
// ตรวจสุขภาพระบบ สำหรับบริการเฝ้าดูเว็บ (UptimeRobot, Better Stack ฯลฯ)
//   ปกติ   → 200 "OK"
//   มีปัญหา → 503 "FAIL: db,mail_queue,..." (บอกแค่ชื่อเรื่อง ไม่เปิดเผยรายละเอียดระบบ)
const NO_SESSION = true;   // ถูกเรียกทุก 1–5 นาที ไม่ต้องสร้าง session
require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$fail = [];
try {
    $pdo = Database::pdo();
    $pdo->query('SELECT 1')->fetchColumn();
    // อีเมลค้างคิวนานผิดปกติ = cron tools/cron/send-mail.php ไม่ทำงาน
    $stuck = (int) $GLOBALS['config']['alerts']['mail_stuck_minutes'];
    $n = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE status = 'queued' AND send_after < NOW() - INTERVAL $stuck MINUTE")->fetchColumn();
    if ($n > 0) $fail[] = 'mail_queue';
} catch (Throwable $ex) {
    error_log('[health] db: ' . $ex->getMessage());
    $fail[] = 'db';
}
foreach (['storage/products', 'storage/logs'] as $d) {
    $p = APP_ROOT . '/' . $d;
    if (!is_dir($p)) @mkdir($p, 0750, true);
    if (!is_writable($p)) { $fail[] = 'storage'; break; }
}
$free = @disk_free_space(APP_ROOT);
if ($free !== false && $free < 500 * 1024 * 1024) $fail[] = 'disk';   // เหลือน้อยกว่า 500 MB

if ($fail) {
    http_response_code(503);
    echo 'FAIL: ' . implode(',', $fail);
} else {
    echo 'OK';
}
