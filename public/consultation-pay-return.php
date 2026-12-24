<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$me = Auth::requireLogin();
$bookingId = (int) input('booking');
$booking = Consultations::bookingForCustomer($bookingId, (int) $me['id']);
if (!$booking) not_found();
$booking = ConsultationPayments::syncBooking($bookingId, (int) $me['id']) ?? $booking;
if ($booking['status'] === 'confirmed') {
    flash('success', 'ชำระเงินสำเร็จ ผู้เชี่ยวชาญได้รับการยืนยันนัดแล้ว');
} else {
    flash('info', 'กำลังรอผลการชำระเงินจากธนาคาร กรุณาตรวจสอบสถานะนัดหมายอีกครั้ง');
}
redirect(url('account/consultations.php'));
