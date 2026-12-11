<?php
/** @var string $toName @var bool $enabled @var string $changedAt @var string $ip */
$subject = $enabled ? 'เปิดยืนยันตัวตน 2 ขั้นแล้ว' : 'ปิดยืนยันตัวตน 2 ขั้นแล้ว';
$preheader = 'ถ้าไม่ใช่คุณ กรุณาตั้งรหัสผ่านใหม่ทันที';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<?php if ($enabled): ?>
<p>บัญชี <?= e($GLOBALS['config']['app_name']) ?> ของคุณ<strong>เปิดยืนยันตัวตน 2 ขั้น</strong>เมื่อ <?= e($changedAt) ?> ต่อไปการเข้าสู่ระบบจะต้องกรอกรหัส 6 หลักจากแอป Authenticator ด้วย</p>
<?php else: ?>
<p>บัญชี <?= e($GLOBALS['config']['app_name']) ?> ของคุณ<strong>ปิดยืนยันตัวตน 2 ขั้น</strong>เมื่อ <?= e($changedAt) ?> ต่อไปเข้าสู่ระบบด้วยรหัสผ่านอย่างเดียว</p>
<?php endif; ?>
<p style="font-size:13px;color:#6b7686;">IP ที่ทำรายการ: <?= e($ip) ?></p>
<p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;">ถ้าคุณไม่ได้ทำรายการนี้เอง อาจมีผู้อื่นเข้าถึงบัญชีของคุณ กรุณาตั้งรหัสผ่านใหม่ทันที และติดต่อเรา</p>
<?php $btnUrl = abs_url('forgot-password.php'); $btnText = 'ตั้งรหัสผ่านใหม่'; require __DIR__ . '/_button.php'; ?>
