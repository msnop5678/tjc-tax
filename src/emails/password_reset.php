<?php
/** @var string $toName @var string $resetUrl @var int $minutes */
$subject = 'ตั้งรหัสผ่านใหม่';
$preheader = 'ลิงก์ตั้งรหัสผ่านใหม่ ใช้ได้ ' . $minutes . ' นาที';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>เราได้รับคำขอตั้งรหัสผ่านใหม่สำหรับบัญชีของคุณ กดปุ่มด้านล่างเพื่อตั้งรหัสผ่านใหม่</p>
<?php $btnUrl = $resetUrl; $btnText = 'ตั้งรหัสผ่านใหม่'; require __DIR__ . '/_button.php'; ?>
<p style="font-size:13px;color:#6b7686;">ลิงก์นี้ใช้ได้ <?= (int) $minutes ?> นาที และใช้ได้ครั้งเดียว<br>
ถ้าคุณไม่ได้ขอตั้งรหัสผ่านใหม่ ไม่ต้องทำอะไร รหัสผ่านเดิมยังใช้ได้ตามปกติ</p>
