<?php
/** @var string $toName @var array $product */
$subject = 'สินค้าของคุณวางขายแล้ว: ' . $product['title'];
$preheader = 'ผ่านการตรวจสอบแล้ว ลูกค้าเห็นและซื้อได้ทันที';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>สินค้า <strong><?= e($product['title']) ?></strong> ผ่านการตรวจสอบและวางขายแล้ว</p>
<?php $btnUrl = abs_url('product.php?slug=' . rawurlencode($product['slug'])); $btnText = 'ดูหน้าสินค้า'; require __DIR__ . '/_button.php'; ?>
<p style="font-size:13px;color:#6b7686;">เคล็ดลับ: แชร์ลิงก์หน้าสินค้าในเพจหรือกลุ่ม LINE ของคุณ เพื่อให้ขายได้เร็วขึ้น</p>
