<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (is_post()) {
    verify_csrf();
    if (input('action') === 'remove') Shop::cartRemove((int) input('product_id'));
    redirect('cart.php');
}

$items = Shop::cartItems(Auth::id());
$total = array_sum(array_map(fn($i) => (int) $i['price_satang'], $items));

$pageTitle = 'ตะกร้าสินค้า';
$activeNav = 'shop';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container"><h1>ตะกร้าสินค้า</h1></div></section>
<div class="container narrow-lg">
  <?php if (!$items): ?>
    <div class="card empty"><p>ตะกร้าว่าง</p><a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">เลือกซื้อไฟล์</a></div>
  <?php else: ?>
    <div class="card">
      <?php foreach ($items as $it): ?>
        <div class="cart-row">
          <a href="<?= e(url('product.php?slug=' . rawurlencode($it['slug']))) ?>"><?= e($it['title']) ?></a>
          <span class="muted small">โดย <?= e($it['seller_name']) ?></span>
          <span class="price"><?= e(Shop::baht($it['price_satang'])) ?></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="product_id" value="<?= (int) $it['id'] ?>">
            <button class="linklike" aria-label="ลบ <?= e($it['title']) ?>">ลบ</button></form>
        </div>
      <?php endforeach; ?>
      <div class="cart-total"><span>รวม</span><strong><?= e($total ? Shop::baht($total) : 'ฟรี') ?></strong></div>
    </div>
    <div class="form-actions">
      <a class="btn btn-ghost" href="<?= e(url('shop.php')) ?>">เลือกซื้อต่อ</a>
      <a class="btn btn-primary" href="<?= e(url('checkout.php')) ?>">ดำเนินการชำระเงิน</a>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
