<?php
// เทียบการชำระเงินกับ Opn เผื่อ webhook มาไม่ถึงหรือเน็ตหลุดตอนตัดบัตร — ตั้งให้รันทุก 5 นาที
//   php tools/cron/sync-payments.php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

if (Payments::provider() !== 'omise') exit("ไม่ได้ใช้ Opn Payments ไม่มีอะไรต้องเทียบ\n");
$lock = fopen(APP_ROOT . '/storage/sync-payments.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit("มี worker อื่นทำงานอยู่\n");

$r = Payments::reconcile();
echo date('Y-m-d H:i:s') . " รายการค้างที่ได้ผลแล้ว {$r['settled']}, รายการที่ระบบไม่เคยบันทึก {$r['adopted']}, error {$r['error']}\n";
exit($r['error'] ? 2 : 0);
