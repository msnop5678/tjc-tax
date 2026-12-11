<?php
/** @var string $toName @var string $code @var string $purpose @var int $minutes @var string $ip */
$subject = 'รหัสยืนยัน ' . $code . ' — ' . $purpose;
$preheader = 'รหัสใช้ได้ ' . $minutes . ' นาที ห้ามบอกรหัสนี้กับใคร';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>รหัสยืนยันสำหรับ<strong><?= e($purpose) ?></strong>ที่ <?= e($GLOBALS['config']['app_name']) ?> คือ</p>
<p style="font-size:34px;font-weight:bold;letter-spacing:8px;color:#2f2a22;background:#f6f1e8;border-radius:10px;padding:14px 0;text-align:center;margin:18px 0;"><?= e($code) ?></p>
<p>รหัสนี้ใช้ได้ <?= (int) $minutes ?> นาที และใช้ได้ครั้งเดียว เจ้าหน้าที่ของเราจะไม่ขอรหัสนี้จากคุณ</p>
<p style="font-size:13px;color:#6b7686;">ขอรหัสจาก IP: <?= e($ip) ?></p>
<?php if (!empty($emailChange)): ?>
<p style="font-size:13px;color:#6b7686;">ถ้าคุณไม่ได้ขอเปลี่ยนอีเมล ไม่ต้องทำอะไร — อีเมลของบัญชีจะไม่เปลี่ยนจนกว่าจะกรอกรหัสนี้</p>
<?php elseif (!empty($signup)): ?>
<p style="font-size:13px;color:#6b7686;">ถ้าคุณไม่ได้สมัครสมาชิก ไม่ต้องทำอะไร — บัญชีจะไม่ถูกสร้างจนกว่าจะกรอกรหัสนี้</p>
<?php else: ?>
<p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;">ถ้าคุณไม่ได้ขอรหัสนี้ แปลว่ามีคนรู้รหัสผ่านของคุณ กรุณาตั้งรหัสผ่านใหม่ทันที</p>
<?php $btnUrl = abs_url('forgot-password.php'); $btnText = 'ตั้งรหัสผ่านใหม่'; require __DIR__ . '/_button.php'; ?>
<?php endif; ?>
