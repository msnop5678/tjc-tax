<?php
// ส่งอีเมลที่ค้างในคิว (ลองใหม่อัตโนมัติ) — ตั้งให้รันทุก 1–5 นาที
//   Windows: Task Scheduler → C:\xampp\php\php.exe "C:\path\tools\cron\send-mail.php"
//   Linux:   * * * * * php /path/to/tools/cron/send-mail.php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$lock = fopen(APP_ROOT . '/storage/send-mail.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit("มี worker อื่นทำงานอยู่\n");

$r = Mail::processQueue(200);
echo date('Y-m-d H:i:s') . " ส่งสำเร็จ {$r['sent']} ฉบับ, ไม่สำเร็จ {$r['failed']} ฉบับ\n";
