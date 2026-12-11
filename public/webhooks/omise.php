<?php
// Webhook จาก Opn Payments
// ตั้งค่าใน Opn Dashboard → Webhooks: https://โดเมนของคุณ/acct_market/webhooks/omise.php
// ไม่เชื่อข้อมูลที่ส่งมา: ใช้แค่ charge id แล้วไปดึงสถานะจริงจาก Opn ด้วย secret key
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('method not allowed');
}
if (Payments::provider() !== 'omise') {
    http_response_code(404);
    exit('not enabled');
}
$raw = file_get_contents('php://input', false, null, 0, 1024 * 1024) ?: '';

try {
    $result = Payments::handleWebhook($raw);
    echo 'ok: ' . $result;
} catch (Throwable $ex) {
    // ตอบ 500 เพื่อให้ Opn ส่ง webhook มาใหม่ภายหลัง
    error_log('[webhook/omise] ' . $ex->getMessage());
    http_response_code(500);
    echo 'error';
}
