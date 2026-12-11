<?php
/** @var string $toName @var array $product @var string $reason */
$subject = 'สินค้ายังไม่ผ่านการตรวจสอบ: ' . $product['title'];
$preheader = str_limit($reason, 90);
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>สินค้า <strong><?= e($product['title']) ?></strong> ยังไม่ผ่านการตรวจสอบ ด้วยเหตุผล:</p>
<p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;"><?= nl2br(e($reason)) ?></p>
<p>แก้ไขตามที่แจ้งแล้วส่งตรวจใหม่ได้เลย</p>
<?php $btnUrl = abs_url('account/product-edit.php?id=' . (int) $product['id']); $btnText = 'แก้ไขสินค้า'; require __DIR__ . '/_button.php'; ?>
