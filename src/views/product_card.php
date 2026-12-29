<?php /** @var array $p สินค้าจาก Shop::search() · @var int $pi ลำดับในรายการ (จังหวะการโผล่) — ใช้ใน .acc-grid */
$isFree = (int) $p['price_satang'] === 0;
$isNew = !$isFree && $p['approved_at'] && strtotime($p['approved_at']) > time() - 30 * 86400;
$cover = $p['cover'];
// ไฟล์รูปแรกหาย → ใช้รูปถัดไปที่ยังมีไฟล์
if ($cover && !existing_images([['url' => $cover]])) $cover = existing_images(Shop::images((int) $p['id']))[0]['url'] ?? null;
?>
<a class="acc-card shop-card rv tilt-card" style="--i:<?= ($pi ?? 0) % 3 ?>" href="<?= e(url('product.php?slug=' . rawurlencode($p['slug']))) ?>">
  <div class="acc-cover tone-<?= 1 + (int) $p['id'] % 3 ?>">
    <?php if ($cover): ?><img src="<?= e(url($cover)) ?>" alt="" loading="lazy">
    <?php else: ?><span class="acc-avatar xl" aria-hidden="true"><?= e(strtoupper($p['file_types'] ?: 'FILE')) ?></span><?php endif; ?>
    <?php if ($isFree): ?><span class="prod-badge free">ฟรี</span><?php elseif ($isNew): ?><span class="prod-badge new">ใหม่</span><?php endif; ?>
  </div>
  <div class="acc-body">
    <h2><?= e(str_limit($p['title'], 70)) ?></h2>
    <div class="muted small">โดย <?= e($p['seller_name']) ?></div>
    <div class="acc-meta">
      <?php if ($p['rating_count'] > 0): ?>
        <span class="rating"><span class="stars">★</span> <?= number_format((float) $p['rating_avg'], 1) ?> <span class="muted small">(<?= (int) $p['rating_count'] ?> รีวิว)</span></span>
      <?php else: ?><span class="muted small">ยังไม่มีรีวิว</span><?php endif; ?>
      <?php if ($p['sales_count'] > 0): ?><span class="muted small">ขายแล้ว <?= number_format((int) $p['sales_count']) ?></span><?php endif; ?>
    </div>
    <p class="muted small acc-desc"><?= e(str_limit(preg_replace('/\s+/u', ' ', (string) $p['description']), 110)) ?></p>
    <div class="tags">
      <?php if ($p['category_name']): ?><span class="tag"><?= e($p['category_name']) ?></span><?php endif; ?>
      <?php if ($p['file_types']): ?><span class="tag"><?= e(strtoupper($p['file_types'])) ?></span><?php endif; ?>
    </div>
    <div class="shop-card-foot">
      <span class="price <?= $isFree ? 'free' : '' ?>"><?= e(Shop::baht($p['price_satang'])) ?></span>
      <span class="acc-more">ดูรายละเอียด <span aria-hidden="true">→</span></span>
    </div>
  </div>
</a>
