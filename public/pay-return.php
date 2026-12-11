<?php
// Opn พาลูกค้ากลับมาที่นี่หลังยืนยัน OTP / 3-D Secure
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$me = Auth::requireLogin();
$order = Shop::orderByNo(input('order'));
if (!$order || (int) $order['buyer_id'] !== (int) $me['id']) not_found();
$payUrl = url('pay.php?order=' . rawurlencode($order['order_no']));

try {
    $order = Payments::syncOrder($order);
} catch (Throwable $ex) {
    error_log('[pay-return] ' . $ex->getMessage());
}

if ($order['status'] === 'paid') {
    flash('success', 'ชำระเงินสำเร็จ ดาวน์โหลดไฟล์ได้เลย');
    redirect('account/purchases.php');
}
$latest = Payments::attempts((int) $order['id'])[0] ?? null;
if ($latest && in_array($latest['status'], ['failed', 'expired'], true)) {
    flash('error', Payments::friendlyError($latest['failure_message']));
} else {
    flash('info', 'กำลังรอผลการชำระเงินจากธนาคาร หน้านี้จะอัปเดตเมื่อได้รับผล');
}
redirect($payUrl);
