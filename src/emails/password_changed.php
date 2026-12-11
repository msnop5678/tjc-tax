<?php
/** @var string $toName @var string $changedAt @var string $ip */
$subject = 'รหัสผ่านบัญชีของคุณถูกเปลี่ยนแล้ว';
$preheader = 'ถ้าไม่ใช่คุณ กรุณาตั้งรหัสผ่านใหม่ทันที';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>รหัสผ่านบัญชี <?= e($GLOBALS['config']['app_name']) ?> ของคุณถูกเปลี่ยนเมื่อ <strong><?= e($changedAt) ?></strong> และระบบได้ออกจากระบบในอุปกรณ์อื่นทั้งหมดแล้ว</p>
<p style="font-size:13px;color:#6b7686;">IP ที่ทำรายการ: <?= e($ip) ?></p>
<p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;">ถ้าคุณไม่ได้เปลี่ยนรหัสผ่านเอง อาจมีผู้อื่นเข้าถึงบัญชีของคุณ กรุณาตั้งรหัสผ่านใหม่ทันที</p>
<?php $btnUrl = abs_url('forgot-password.php'); $btnText = 'ตั้งรหัสผ่านใหม่'; require __DIR__ . '/_button.php'; ?>
