<?php
// หน้า QR เรียกทุกไม่กี่วินาทีเพื่อเช็กว่าจ่ายแล้วหรือยัง (JSON)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$me = Auth::user();
$order = $me ? Shop::orderByNo(input('order')) : null;
if (!$order || (int) $order['buyer_id'] !== (int) $me['id']) {
    http_response_code(404);
    exit(json_encode(['status' => 'not_found']));
}

// ถามสถานะจาก Opn ไม่บ่อยกว่า 1 ครั้ง / 3 วินาที ต่อ session
$last = $_SESSION['pay_sync_at'] ?? 0;
if ($order['status'] === 'pending' && Payments::provider() === 'omise' && time() - $last >= 3) {
    $_SESSION['pay_sync_at'] = time();
    session_write_close();
    $order = Payments::syncOrder($order);
}

$out = ['status' => $order['status']];
if ($order['status'] === 'paid') {
    $out['redirect'] = url('pay.php?order=' . rawurlencode($order['order_no']));   // pay.php แสดงผลการชำระแล้วพาไปหน้าไฟล์ของฉัน
} elseif ($order['status'] === 'pending' && Payments::provider() === 'omise' && !Payments::activePromptPay((int) $order['id'])) {
    $out['status'] = 'expired';   // QR หมดอายุหรือล้มเหลว ให้หน้าเว็บรีเฟรชเพื่อสร้างใหม่
}
echo json_encode($out);
