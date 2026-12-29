<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (is_post()) {
    verify_csrf();
    if (input('action') === 'remove') Shop::cartRemove((int) input('product_id'));
    if (input('action') === 'clear') Shop::cartClear();
    redirect('cart.php');
}

$items = Shop::cartItems(Auth::id());
$total = array_sum(array_map(fn($i) => (int) $i['price_satang'], $items));

$pageTitle = 'ตะกร้าสินค้า';
$activeNav = 'shop';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container"><h1>ตะกร้าสินค้า</h1></div></section>
<div class="container">
  <?php if (!$items): ?>
    <div class="card empty"><p>ตะกร้าว่าง</p><a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">เลือกซื้อไฟล์</a></div>
  <?php else: ?>
    <div class="cart-layout">
      <div>
        <ul class="cart-list">
          <?php foreach ($items as $it):
              $href = url('product.php?slug=' . rawurlencode($it['slug']));
              $cover = $it['cover'];
              if ($cover && !existing_images([['url' => $cover]])) $cover = existing_images(Shop::images((int) $it['id']))[0]['url'] ?? null;
          ?>
            <li class="cart-item">
              <a class="cart-cover" href="<?= e($href) ?>" tabindex="-1" aria-hidden="true">
                <?php if ($cover): ?><img src="<?= e(url($cover)) ?>" alt=""><?php else: ?><?= product_placeholder_html($it, '460x215') ?><?php endif; ?>
              </a>
              <div class="cart-info">
                <a class="cart-title" href="<?= e($href) ?>"><?= e($it['title']) ?></a>
                <span class="muted small">โดย <?= e($it['seller_name']) ?></span>
              </div>
              <div class="cart-side">
                <strong><?= e(Shop::baht($it['price_satang'])) ?></strong>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="product_id" value="<?= (int) $it['id'] ?>">
                  <button class="btn btn-sm btn-ghost set-danger-link" aria-label="ลบ <?= e($it['title']) ?>">ลบ</button></form>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
        <div class="cart-foot">
          <a class="btn btn-ghost" href="<?= e(url('shop.php')) ?>">เลือกซื้อต่อ</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear">
            <button class="btn btn-sm btn-ghost set-danger-link" data-confirm="ลบสินค้าทั้งหมดออกจากตะกร้า?">ลบทั้งหมด</button></form>
        </div>
      </div>
      <aside class="card cart-summary" aria-label="สรุปยอด">
        <div class="cart-sum"><span>ยอดรวม (<?= count($items) ?> รายการ)</span><strong><?= e($total ? Shop::baht($total) : 'ฟรี') ?></strong></div>
        <a class="btn btn-primary btn-block" href="<?= e(url('checkout.php')) ?>">ดำเนินการชำระเงิน</a>
      </aside>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
