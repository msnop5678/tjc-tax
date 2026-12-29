<?php
/** @var string $toName @var array $order @var array $items */
$subject = 'ลูกค้าจ่ายเงินแล้วแต่ไฟล์หาย: ' . $order['order_no'];
$preheader = 'ลูกค้ายังดาวน์โหลดไม่ได้ ต้องนำไฟล์กลับมาหรือคืนเงิน';
?>
<p>คำสั่งซื้อ <strong><?= e($order['order_no']) ?></strong> ชำระเงินแล้ว แต่ไฟล์ต่อไปนี้ไม่อยู่ในระบบ ลูกค้าจึงดาวน์โหลดไม่ได้</p>
<ul>
  <?php foreach ($items as $it): ?>
    <li><strong><?= e($it['title']) ?></strong> · <?= e(Shop::baht($it['price_satang'])) ?> · <a href="<?= e(abs_url('admin/product.php?id=' . (int) $it['product_id'])) ?>">ดูสินค้า</a></li>
  <?php endforeach; ?>
</ul>
<p>นำไฟล์กลับมา หรือให้ผู้ขายอัปโหลดใหม่และตรวจให้ผ่าน แล้วแจ้งลูกค้า ถ้าทำไม่ได้ให้คืนเงิน รายได้ของรายการนี้จะไม่เข้ารอบโอนให้ผู้ขายจนกว่าลูกค้าจะดาวน์โหลดได้</p>
<?php $btnUrl = abs_url('admin/?tab=orders'); $btnText = 'ไปหน้าคำสั่งซื้อ'; require __DIR__ . '/_button.php'; ?>
