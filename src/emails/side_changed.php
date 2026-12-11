<?php
/** @var string $toName @var string $from @var string $to @var string $side @var string $by @var string $changedAt */
$app = $GLOBALS['config']['app_name'];
$subject = "บัญชี $app ของคุณเปลี่ยนเป็นฝั่ง$to แล้ว";
$preheader = "จาก$from เป็น$to โดย $by";
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p><strong><?= e($by) ?></strong> เปลี่ยนบัญชีของคุณจากฝั่ง<strong><?= e($from) ?></strong> เป็นฝั่ง<strong><?= e($to) ?></strong> เมื่อ <?= e($changedAt) ?></p>
<?php if ($side === 'accountant'): ?>
<p>คุณลงโปรไฟล์สำนักงานในทำเนียบได้แล้ว ถ้าต้องการลงขายไฟล์ ให้กรอกข้อมูลผู้ให้บริการ (ยืนยันตัวตน) ให้ครบก่อน</p>
<?php $btnUrl = abs_url('account/provider.php'); $btnText = 'กรอกข้อมูลผู้ให้บริการ'; require __DIR__ . '/_button.php'; ?>
<?php elseif ($side === 'admin'): ?>
<p>คุณเป็นผู้ดูแลระบบแล้ว ใช้ได้ทุกเมนูในหลังบ้าน เมื่อเข้าสู่ระบบจากเครื่องใหม่ต้องกรอกรหัส 6 หลักที่ส่งมาทางอีเมลนี้ และทุกการกระทำจะถูกบันทึกไว้</p>
<?php $btnUrl = abs_url('admin/'); $btnText = 'ไปหน้าหลังบ้าน'; require __DIR__ . '/_button.php'; ?>
<?php else: ?>
<p>คุณยังเข้าสู่ระบบ ซื้อไฟล์ และใช้โปรแกรมคำนวณภาษีได้ตามปกติ</p>
<?php if (!empty($suspended)): ?>
<p>สินค้าที่คุณลงขายไว้ <strong><?= (int) $suspended ?> รายการ</strong> ถูกระงับการขายแล้ว ผู้ที่ซื้อไปก่อนหน้านี้ยังดาวน์โหลดได้ตามปกติ</p>
<?php endif; ?>
<?php endif; ?>
<p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;">ถ้าคุณไม่ได้ขอเปลี่ยนแปลงนี้ กรุณาติดต่อเรา</p>
