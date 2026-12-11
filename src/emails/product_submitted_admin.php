<?php
/** @var string $toName @var array $product @var string $sellerName */
$subject = 'สินค้ารอตรวจ: ' . $product['title'];
$preheader = 'จาก ' . $sellerName;
?>
<p>มีสินค้าใหม่รอตรวจสอบ</p>
<p><strong><?= e($product['title']) ?></strong><br>
  ผู้ขาย: <?= e($sellerName) ?> · ราคา <?= e(Shop::baht($product['price_satang'])) ?> · ไฟล์ <?= e(strtoupper((string) $product['file_types'])) ?>
  <?php if ($product['has_macro']): ?><br><strong style="color:#b4432f;">มี Macro — ต้องตรวจโค้ด VBA ก่อนอนุมัติ</strong><?php endif; ?></p>
<?php $btnUrl = abs_url('admin/'); $btnText = 'ไปหน้าตรวจสินค้า'; require __DIR__ . '/_button.php'; ?>
