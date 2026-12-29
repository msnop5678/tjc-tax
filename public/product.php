<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$p = Shop::findBySlug(input('slug'));
$me = Auth::user();
if (!$p || !Shop::canView($p, $me)) not_found();
$pid = (int) $p['id'];
$selfUrl = url('product.php?slug=' . rawurlencode($p['slug']));
$isSeller = $me && (int) $me['id'] === (int) $p['seller_id'];
$owned = $me && Shop::owns((int) $me['id'], $pid);
$inCart = in_array($pid, Shop::cartIds(), true);
$reviewError = null;

if (is_post()) {
    verify_csrf();
    $action = input('action');
    if ($action === 'add_to_cart' || $action === 'buy_now') {
        if ($p['status'] !== 'approved') not_found();
        if ($isSeller) { flash('error', 'ไม่สามารถซื้อสินค้าของตัวเองได้'); redirect($selfUrl); }
        if ($owned) { flash('info', 'คุณมีไฟล์นี้แล้ว ดาวน์โหลดได้ที่หน้า "ไฟล์ของฉัน"'); redirect($selfUrl); }
        if (Shop::fileMissing($pid)) { flash('error', 'ไฟล์ของสินค้านี้ไม่พร้อมขายชั่วคราว'); redirect($selfUrl); }
        Shop::cartAdd($pid);
        if ($action === 'buy_now') redirect('checkout.php');
        flash('success', 'เพิ่มลงตะกร้าแล้ว');
        redirect($selfUrl);
    }
    if ($action === 'review') {
        $rating = (int) input('rating');
        if (!$owned) $reviewError = 'รีวิวได้เฉพาะผู้ที่ซื้อไฟล์นี้แล้ว';
        elseif ($rating < 1 || $rating > 5) $reviewError = 'กรุณาเลือกคะแนน 1–5 ดาว';
        elseif (Shop::hasReviewed((int) $me['id'], $pid)) $reviewError = 'คุณรีวิวไฟล์นี้แล้ว';
        else {
            $comment = str_limit(input('comment'), 1000);
            Shop::addReview((int) $me['id'], $pid, $rating, $comment);
            Notify::productReviewPosted($pid, (int) $me['id'], $rating, $comment);
            flash('success', 'ขอบคุณสำหรับรีวิว');
            redirect($selfUrl . '#reviews');
        }
    }
}

$images = existing_images(Shop::images($pid));
$file = Shop::currentFile($pid) ?? Shop::newestFile($pid);   // สินค้าที่ยังไม่เคยผ่านการตรวจ: ให้ผู้ขายและทีมงานเห็นข้อมูลไฟล์
$reviews = Shop::reviews($pid);
$canReview = $owned && !Shop::hasReviewed((int) $me['id'], $pid);
$sellerOffice = Accountants::findByUser((int) $p['seller_id']);
$related = $p['category_id'] ? array_slice(array_values(array_filter(
    Shop::search(['category' => (int) $p['category_id']])['rows'], fn($r) => (int) $r['id'] !== $pid)), 0, 3) : [];
$isFree = (int) $p['price_satang'] === 0;

$pageTitle = $p['title'] . ' – ' . $GLOBALS['config']['app_name'];
$pageDescription = str_limit(preg_replace('/\s+/', ' ', $p['description']), 160);
$activeNav = 'shop';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="crumb-bar">
  <div class="container">
    <a href="<?= e(url('')) ?>">หน้าแรก</a><span aria-hidden="true">›</span>
    <a href="<?= e(url('shop.php')) ?>">ร้านไฟล์บัญชี</a><span aria-hidden="true">›</span>
    <?php if ($p['category_name']): ?><a href="<?= e(url('shop.php?category=' . (int) $p['category_id'])) ?>"><?= e($p['category_name']) ?></a><?php endif; ?>
    <span class="crumb-sep" aria-hidden="true"></span><span class="crumb-current"><?= e(str_limit($p['title'], 60)) ?></span>
  </div>
</div>

<div class="container">
  <?php if ($p['status'] !== 'approved'): ?>
    <div class="alert alert-<?= in_array($p['status'], ['rejected', 'suspended'], true) ? 'error' : 'warn' ?>">สถานะ: <?= e(Shop::STATUS_LABELS[$p['status']]) ?> — หน้านี้ยังไม่แสดงต่อสาธารณะ
      <?php if ($p['reject_reason']): ?><br>เหตุผล: <?= e($p['reject_reason']) ?><?php endif; ?></div>
  <?php endif; ?>

  <div class="pd-layout">
    <div class="pd-gallery">
      <?php if ($images): ?>
        <?php if (count($images) > 1): ?>
          <div class="thumbs">
            <?php foreach ($images as $img): ?>
              <button type="button" data-gallery="gallery-main" data-src="<?= e(url($img['url'])) ?>"><img src="<?= e(url($img['url'])) ?>" alt="" loading="lazy"></button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="pd-main-img"><img id="gallery-main" src="<?= e(url($images[0]['url'])) ?>" alt="ภาพตัวอย่าง <?= e($p['title']) ?>"></div>
      <?php else: ?>
        <div class="pd-main-img prod-cover"><?= product_placeholder_html($p, '800x800') ?></div>
      <?php endif; ?>
    </div>

    <div class="pd-info buy-box">
      <h1><?= e($p['title']) ?></h1>
      <div class="price-lg <?= $isFree ? 'free' : '' ?>"><?= e(Shop::baht($p['price_satang'])) ?></div>
      <div class="pd-rating">
        <?php if ($p['rating_count'] > 0): ?>
          <span class="stars"><?= stars((float) $p['rating_avg']) ?></span> <?= number_format((float) $p['rating_avg'], 1) ?>
          <span class="pd-divider" aria-hidden="true"></span><a href="#reviews" class="muted"><?= (int) $p['rating_count'] ?> รีวิวจากผู้ซื้อ</a>
        <?php else: ?><span class="muted">ยังไม่มีรีวิว</span><?php endif; ?>
        <span class="pd-divider" aria-hidden="true"></span><span class="muted">ขายแล้ว <?= number_format((int) $p['sales_count']) ?></span>
      </div>
      <?php if (mb_strlen($p['description']) > 220): ?><p class="pd-lead"><?= e(str_limit(preg_replace('/\s+/u', ' ', $p['description']), 220)) ?></p><?php endif; ?>

      <div class="pd-actions">
        <?php if ($isSeller): ?>
          <a class="btn btn-primary" href="<?= e(url('account/product-edit.php?id=' . $pid)) ?>">แก้ไขสินค้า</a>
          <a class="btn btn-outline" href="<?= e(url('download.php?product=' . $pid)) ?>">ดาวน์โหลดไฟล์ของฉัน</a>
        <?php elseif ($owned): ?>
          <a class="btn btn-primary btn-lg" href="<?= e(url('download.php?product=' . $pid)) ?>">ดาวน์โหลด</a>
          <a class="btn btn-outline btn-lg" href="<?= e(url('account/purchases.php')) ?>">ไฟล์ของฉัน</a>
          <p class="muted small">คุณมีไฟล์นี้แล้ว</p>
        <?php elseif ($p['status'] === 'approved' && Shop::fileMissing($pid)): ?>
          <div class="alert alert-error">ไฟล์ของสินค้านี้ไม่พร้อมขายชั่วคราว</div>
        <?php elseif ($p['status'] === 'approved'): ?>
          <form method="post">
            <?= csrf_field() ?>
            <button class="btn btn-primary btn-lg" name="action" value="buy_now"><?= $isFree ? 'รับไฟล์ฟรี' : 'ซื้อเลย' ?></button>
            <?php if ($inCart): ?>
              <a class="btn btn-outline btn-lg" href="<?= e(url('cart.php')) ?>">อยู่ในตะกร้าแล้ว · ไปที่ตะกร้า</a>
            <?php else: ?>
              <button class="btn btn-outline btn-lg" name="action" value="add_to_cart">เพิ่มลงตะกร้า</button>
            <?php endif; ?>
          </form>
        <?php endif; ?>
      </div>

      <dl class="pd-meta">
        <dt>ชนิดไฟล์</dt><dd><?= e(strtoupper($p['file_types'] ?: '-')) ?><?= $file ? ' · ' . e(Uploads::humanSize((int) $file['size_bytes'])) : '' ?></dd>
        <dt>เวอร์ชัน</dt><dd><?= $file ? (int) $file['version'] : '-' ?></dd>
        <dt>สิทธิ์การใช้งาน</dt><dd><?= e(Shop::LICENSE_LABELS[$p['license_type']]) ?></dd>
        <dt>ดาวน์โหลดได้</dt><dd><?= (int) $GLOBALS['config']['shop']['max_downloads'] ?> ครั้ง</dd>
        <?php if ($p['category_name']): ?><dt>หมวดหมู่</dt><dd><a class="pill-link" href="<?= e(url('shop.php?category=' . (int) $p['category_id'])) ?>"><?= e($p['category_name']) ?></a></dd><?php endif; ?>
        <dt>ผู้ขาย</dt><dd><?php if ($sellerOffice): ?><a class="pill-link" href="<?= e(url('accountant.php?slug=' . rawurlencode($sellerOffice['slug']))) ?>"><?= e($p['seller_name']) ?></a><?php else: ?><strong><?= e($p['seller_name']) ?></strong><?php endif; ?></dd>
      </dl>
      <?php if ($p['has_macro']): ?>
        <p class="alert alert-warn small">ไฟล์นี้มี Macro (VBA) ผ่านการตรวจสอบโดยทีมงานแล้ว เมื่อเปิดใน Excel ให้กด "Enable Content" เพื่อใช้งาน</p>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="pd-tabs-wrap">
  <div class="container">
    <nav class="pd-tabs"><a href="#detail" class="active">รายละเอียด</a><a href="#reviews">รีวิว (<?= count($reviews) ?>)</a></nav>
    <div class="pd-detail prewrap" id="detail"><?= e($p['description']) ?></div>

    <div class="pd-reviews" id="reviews">
      <h2 class="card-title">รีวิวจากผู้ซื้อ</h2>
      <?php if (!$reviews): ?><p class="muted">ยังไม่มีรีวิว</p><?php endif; ?>
      <?php foreach ($reviews as $r): ?>
        <div class="review">
          <div class="review-head"><span class="review-avatar" aria-hidden="true"><?= e(mb_substr($r['display_name'], 0, 1)) ?></span>
            <div><strong><?= e($r['display_name']) ?></strong><div class="small"><span class="stars"><?= stars((float) $r['rating']) ?></span> <span class="muted">· <?= e(thai_date($r['created_at'])) ?></span></div></div></div>
          <?php if ($r['comment']): ?><p class="prewrap"><?= e($r['comment']) ?></p><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($reviewError): ?><div class="alert alert-error"><?= e($reviewError) ?></div><?php endif; ?>
      <?php if ($canReview): ?>
        <form method="post" class="review-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="review">
          <h3 class="h4">รีวิวไฟล์นี้</h3>
          <div class="star-input" role="radiogroup" aria-label="คะแนน">
            <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" name="rating" id="star<?= $i ?>" value="<?= $i ?>"><label for="star<?= $i ?>" title="<?= $i ?> ดาว">★</label><?php endfor; ?>
          </div>
          <label class="field"><span>ความคิดเห็น (ไม่บังคับ)</span><textarea name="comment" rows="3" maxlength="1000"></textarea></label>
          <button class="btn btn-primary">ส่งรีวิว</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($related): ?>
<section class="section">
  <div class="container">
    <div class="section-head"><h2>ไฟล์ที่เกี่ยวข้อง</h2></div>
    <div class="acc-grid">
      <?php foreach ($related as $pi => $p) require APP_ROOT . '/src/views/product_card.php'; ?>
    </div>
    <div class="center"><a class="btn btn-outline" href="<?= e(url('shop.php')) ?>">ดูไฟล์ทั้งหมด</a></div>
  </div>
</section>
<?php endif; ?>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
