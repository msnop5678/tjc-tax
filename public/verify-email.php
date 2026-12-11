<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

// GET ?token=  → ยืนยันอีเมล
// POST action=resend → ส่งลิงก์ใหม่ (ต้องล็อกอิน)
if (is_post()) {
    verify_csrf();
    $me = Auth::requireLogin();
    if (!EmailVerification::pending($me)) {
        flash('info', 'อีเมลของคุณยืนยันแล้ว');
    } elseif (EmailVerification::send((int) $me['id'])) {
        flash('success', 'ส่งลิงก์ยืนยันไปที่ ' . $me['email'] . ' แล้ว กรุณาเช็กกล่องจดหมาย (และโฟลเดอร์สแปม)');
    } else {
        flash('error', 'ส่งลิงก์บ่อยเกินไป กรุณารอ 1 ชั่วโมงแล้วลองใหม่');
    }
    redirect(safe_next(input('next'), 'account/'));
}

$res = EmailVerification::confirm(input('token'));
if ($res) {
    flash('success', $res['purpose'] === 'change' ? 'เปลี่ยนอีเมลเรียบร้อย ครั้งต่อไปเข้าสู่ระบบด้วยอีเมลใหม่' : 'ยืนยันอีเมลเรียบร้อย ขอบคุณครับ');
    redirect(Auth::id() === $res['user_id'] ? 'account/' : url('login.php'));
}
flash('error', 'ลิงก์ยืนยันไม่ถูกต้อง หมดอายุ หรือถูกใช้ไปแล้ว — เข้าสู่ระบบแล้วกด "ส่งลิงก์ใหม่" ได้');
redirect(Auth::id() ? 'account/' : url('login.php'));
