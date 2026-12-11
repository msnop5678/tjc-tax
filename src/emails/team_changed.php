<?php
/** @var string $toName @var string $kind added|changed|removed @var array $perms @var string $by @var string $changedAt */
$app = $GLOBALS['config']['app_name'];
$subject = ['added' => "คุณถูกเพิ่มเป็นทีมงานหลังบ้าน $app", 'changed' => "สิทธิ์ทีมงานหลังบ้าน $app ของคุณเปลี่ยนแล้ว", 'removed' => "คุณถูกนำออกจากทีมงานหลังบ้าน $app"][$kind];
$preheader = 'โดย ' . $by . ' เมื่อ ' . $changedAt;
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<?php if ($kind === 'removed'): ?>
<p><strong><?= e($by) ?></strong> นำคุณออกจากทีมงานหลังบ้าน <?= e($app) ?> เมื่อ <?= e($changedAt) ?> บัญชีของคุณยังใช้งานได้ตามปกติ แต่เข้าหน้าหลังบ้านไม่ได้อีก</p>
<?php else: ?>
<p><strong><?= e($by) ?></strong> <?= $kind === 'added' ? 'เพิ่มคุณเป็นทีมงานหลังบ้าน' : 'แก้สิทธิ์ทีมงานหลังบ้านของคุณ' ?> <?= e($app) ?> เมื่อ <?= e($changedAt) ?> ตอนนี้คุณใช้เมนูเหล่านี้ได้:</p>
<ul>
<?php foreach ($perms as $p): ?>  <li><?= e($p) ?></li>
<?php endforeach; ?></ul>
<p>เมื่อเข้าสู่ระบบจากเครื่องใหม่ จะต้องกรอกรหัส 6 หลักที่ส่งมาทางอีเมลนี้ด้วย และทุกการกระทำในหลังบ้านจะถูกบันทึกไว้</p>
<?php $btnUrl = abs_url('admin/'); $btnText = 'ไปหน้าหลังบ้าน'; require __DIR__ . '/_button.php'; ?>
<?php endif; ?>
<p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;">ถ้าคุณไม่รู้จักรายการนี้ กรุณาติดต่อเราทันที</p>
