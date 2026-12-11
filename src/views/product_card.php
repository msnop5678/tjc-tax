<?php /** @var array $p */
$isFree = (int) $p['price_satang'] === 0;
$isNew = !$isFree && !empty($p['approved_at']) && strtotime($p['approved_at']) > time() - 30 * 86400;
?>
<a class="card prod-card" href="<?= e(url('product.php?slug=' . rawurlencode($p['slug']))) ?>">
  <div class="prod-cover">
    <?php if (!empty($p['cover'])): ?>
      <img src="<?= e(url($p['cover'])) ?>" alt="" loading="lazy">
    <?php else: ?>
      <span class="prod-ext"><?= e(strtoupper($p['file_types'] ?: 'FILE')) ?></span>
    <?php endif; ?>
    <?php if ($isFree): ?><span class="prod-badge free">ฟรี</span><?php elseif ($isNew): ?><span class="prod-badge new">ใหม่</span><?php endif; ?>
  </div>
  <div class="prod-body">
    <h2><?= e(str_limit($p['title'], 70)) ?></h2>
    <div class="muted small"><?= e($p['category_name'] ?? '') ?> · โดย <?= e($p['seller_name']) ?></div>
    <div class="prod-foot">
      <span class="price <?= $isFree ? 'free' : '' ?>"><?= e(Shop::baht($p['price_satang'])) ?></span>
      <span class="muted small">
        <?php if ($p['rating_count'] > 0): ?><span class="stars">★</span> <?= number_format((float) $p['rating_avg'], 1) ?> · <?php endif; ?>
        <?= $p['sales_count'] > 0 ? 'ขายแล้ว ' . number_format((int) $p['sales_count']) : 'ใหม่' ?>
      </span>
    </div>
  </div>
  <span class="prod-overlay" aria-hidden="true">
    <span class="prod-overlay-btn">ดูรายละเอียด</span>
    <span class="prod-overlay-meta">ไฟล์ <?= e(strtoupper($p['file_types'] ?: '-')) ?> · ดาวน์โหลดทันทีหลังชำระเงิน</span>
  </span>
</a>
