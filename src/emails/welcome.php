<?php
/** @var string $toName */
$subject = 'ยินดีต้อนรับสู่ ' . $GLOBALS['config']['app_name'];
$preheader = 'คำนวณภาษีฟรี หานักบัญชี และซื้อไฟล์งานบัญชีพร้อมใช้';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>ขอบคุณที่สมัครสมาชิก สิ่งที่คุณทำได้ตอนนี้:</p>
<ul>
  <li><a href="<?= e(abs_url('tax-calculator.php')) ?>">คำนวณและวางแผนภาษี</a> ฟรี</li>
  <li><a href="<?= e(abs_url('accountants.php')) ?>">หานักบัญชี</a> ตามจังหวัดและบริการ</li>
  <li><a href="<?= e(abs_url('shop.php')) ?>">ซื้อไฟล์งานบัญชี</a> หรือ<a href="<?= e(abs_url('account/products.php')) ?>">ลงขายไฟล์ของคุณ</a></li>
</ul>
<p style="color:#6b7686;font-size:13px;">ถ้าคุณไม่ได้สมัครสมาชิก ไม่ต้องทำอะไร และสามารถแจ้งเราได้</p>
