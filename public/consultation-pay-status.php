<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$me = Auth::user();
$bookingId = (int) input('booking');
$booking = $me ? Consultations::bookingForCustomer($bookingId, (int) $me['id']) : null;
if (!$booking) json_reply(['status' => 'not_found'], 404);

$syncAt = $_SESSION['consultation_pay_sync_at'][$bookingId] ?? 0;
if ($booking['status'] === 'payment_pending' && Payments::provider() === 'omise' && time() - $syncAt >= 3) {
    $_SESSION['consultation_pay_sync_at'][$bookingId] = time();
    session_write_close();
    $booking = ConsultationPayments::syncBooking($bookingId, (int) $me['id']) ?? $booking;
}

$status = $booking['status'];
if ($status === 'payment_pending' && Payments::provider() === 'omise') {
    $latest = ConsultationPayments::attempts($bookingId)[0] ?? null;
    if ($latest && in_array($latest['status'], ['failed', 'expired'], true)) $status = 'expired';
}
json_reply([
    'status' => $status,
    'redirect' => $status === 'confirmed' ? url('account/consultations.php') : null,
]);
