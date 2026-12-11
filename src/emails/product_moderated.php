<?php
/** @var string $toName @var array $product @var string $action (suspend / send_back / reinstate) @var string $reason */
$subject = match ($action) {
    'suspend'   => 'สินค้าถูกระงับการขาย: ',
    'send_back' => 'สินค้าถูกส่งกลับให้แก้ไข: ',
    default     => 'สินค้ากลับมาวางขายแล้ว: ',
} . $product['title'];
$preheader = $reason !== '' ? str_limit($reason, 90) : 'สินค้าของคุณแสดงในร้านอีกครั้ง';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<?php if ($action === 'suspend'): ?>
  <p>ทีมงานได้<strong>ระงับการขาย</strong>สินค้า <strong><?= e($product['title']) ?></strong> ชั่วคราว ด้วยเหตุผล:</p>
  <p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;"><?= nl2br(e($reason)) ?></p>
  <p>ระหว่างนี้สินค้าจะไม่แสดงในร้านและแก้ไขไม่ได้ ผู้ที่ซื้อไปแล้วยังดาวน์โหลดได้ตามปกติ หากต้องการชี้แจงหรืออุทธรณ์ กรุณาตอบกลับอีเมลนี้</p>
<?php elseif ($action === 'send_back'): ?>
  <p>ทีมงานส่งสินค้า <strong><?= e($product['title']) ?></strong> กลับให้แก้ไข ด้วยเหตุผล:</p>
  <p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;"><?= nl2br(e($reason)) ?></p>
  <p>สินค้าจะไม่แสดงในร้านจนกว่าจะแก้ไขและส่งตรวจใหม่</p>
  <?php $btnUrl = abs_url('account/product-edit.php?id=' . (int) $product['id']); $btnText = 'แก้ไขสินค้า'; require __DIR__ . '/_button.php'; ?>
<?php else: ?>
  <p>สินค้า <strong><?= e($product['title']) ?></strong> กลับมาวางขายในร้านแล้ว</p>
  <?php $btnUrl = abs_url('product.php?slug=' . rawurlencode($product['slug'])); $btnText = 'ดูหน้าสินค้า'; require __DIR__ . '/_button.php'; ?>
<?php endif; ?>
