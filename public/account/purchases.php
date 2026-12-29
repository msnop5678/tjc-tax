<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$items = Shop::purchases((int) $me['id']);
$pending = Shop::pendingOrders((int) $me['id']);

foreach ($items as &$it) {
    // ไฟล์รูปแรกหาย → ใช้รูปถัดไปที่ยังมีไฟล์
    if ($it['cover'] && !existing_images([['url' => $it['cover']]])) $it['cover'] = existing_images(Shop::images((int) $it['product_id']))[0]['url'] ?? null;
    $it['has_update'] = $it['last_download'] && $it['file_at'] > $it['last_download'];
}
unset($it);

// ไฟล์ที่เลือก (?item=รหัสสินค้า) เลือกได้เฉพาะที่ซื้อแล้ว ไม่ระบุหรือไม่ใช่ของเรา = รายการแรก
$want = (int) input('item');
$picked = array_values(array_filter($items, fn($i) => (int) $i['product_id'] === $want))[0] ?? null;
$cur = $picked ?? $items[0] ?? null;

$pageTitle = 'ไฟล์ของฉัน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<?php if (!$cur): ?><section class="page-hero"><div class="container"><h1>ไฟล์ของฉัน</h1><p>ไฟล์ที่ซื้อแล้ว ดาวน์โหลดเวอร์ชันล่าสุดได้ที่นี่</p></div></section><?php endif; ?>
<div class="container">
  <?php foreach ($pending as $o): ?>
    <div class="alert alert-warn alert-act"><span>คำสั่งซื้อ <?= e($o['order_no']) ?> (<?= e(Shop::baht($o['total_satang'])) ?>) ยังไม่ได้ชำระเงิน</span><a class="btn btn-sm btn-primary" href="<?= e(url('pay.php?order=' . rawurlencode($o['order_no']))) ?>">ชำระเงิน</a></div>
  <?php endforeach; ?>

  <?php if (!$cur): ?>
    <div class="card empty"><p>ยังไม่มีไฟล์</p><a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">ไปที่ร้านไฟล์บัญชี</a></div>
  <?php else:
      $file = Shop::fileMissing((int) $cur['product_id']) ? null : Shop::currentFile((int) $cur['product_id']);
      $used = (int) $cur['download_count'];
      $max = (int) $cur['max_downloads'];
      $prodUrl = url('product.php?slug=' . rawurlencode($cur['slug']));
  ?>
    <?php /* มือถือแสดงทีละส่วน: ยังไม่เลือก = รายการ, เลือกแล้ว (is-item) = รายละเอียด */ ?>
    <div class="lib<?= $picked ? ' is-item' : '' ?>">
      <nav class="lib-side" aria-label="ไฟล์ที่ซื้อแล้ว">
        <h1>ไฟล์ของฉัน <span>(<?= count($items) ?>)</span></h1>
        <div class="lib-search"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg><input type="search" placeholder="ค้นหาไฟล์" aria-label="ค้นหาไฟล์" data-list-filter="lib-list"></div>
        <ul id="lib-list" class="lib-list">
          <?php foreach ($items as $it): $on = $it['product_id'] === $cur['product_id']; ?>
            <li><a href="<?= e(url('account/purchases.php?item=' . (int) $it['product_id'])) ?>"<?= $on ? ' class="active" aria-current="page"' : '' ?>>
              <?php if ($it['cover']): ?><img src="<?= e(url($it['cover'])) ?>" alt="" loading="lazy"><?php else: ?><span class="lib-ext" aria-hidden="true"><?= e(strtoupper(explode(',', (string) $it['file_types'])[0] ?: 'FILE')) ?></span><?php endif; ?>
              <span class="lib-name"><?= e($it['title']) ?><small><?= e(strtoupper((string) $it['file_types']) ?: 'FILE') ?> · ซื้อเมื่อ <?= e(thai_date($it['paid_at'])) ?></small></span>
              <?php if ($it['has_update']): ?><span class="lib-dot" title="มีเวอร์ชันใหม่"><span class="sr-only">มีเวอร์ชันใหม่</span></span><?php endif; ?>
            </a></li>
          <?php endforeach; ?>
        </ul>
        <p class="lib-none muted small" role="status" hidden>ไม่พบไฟล์ที่ค้นหา</p>
      </nav>

      <article class="lib-main">
        <div class="lib-back"><a class="pill-link is-back" href="<?= e(url('account/purchases.php')) ?>">ไฟล์ทั้งหมด</a></div>
        <div class="lib-hero">
          <?php if ($cur['cover']): ?><img src="<?= e(url($cur['cover'])) ?>" alt=""><?php else: ?><?= product_placeholder_html($cur, '960x360') ?><?php endif; ?>
          <h2><?= e($cur['title']) ?></h2>
        </div>
        <div class="lib-bar">
          <?php if (!$file): ?><span class="btn btn-ghost is-off">ไฟล์ไม่พร้อมชั่วคราว</span>
          <?php elseif ($used < $max): ?><a class="btn btn-primary lib-get" href="<?= e(url('download.php?product=' . (int) $cur['product_id'])) ?>"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 11l5 5 5-5M4 20h16"/></svg>ดาวน์โหลด</a>
          <?php else: ?><span class="btn btn-ghost is-off">ครบจำนวนครั้ง</span><?php endif; ?>
          <dl>
            <div><dt>ขนาดไฟล์</dt><dd><?= $file && $file['size_bytes'] !== null ? e(Uploads::humanSize((int) $file['size_bytes'])) : '-' ?></dd></div>
            <div><dt>โหลดล่าสุด</dt><dd><?= $cur['last_download'] ? e(thai_date($cur['last_download'])) : 'ยังไม่เคย' ?></dd></div>
            <div><dt>ดาวน์โหลดแล้ว</dt><dd><?= $used ?>/<?= $max ?> ครั้ง</dd></div>
          </dl>
        </div>
        <div class="lib-links">
          <a class="pill-link" href="<?= e($prodUrl) ?>">หน้าสินค้า</a>
          <a class="pill-link is-out" href="<?= e(url('account/receipt.php?order=' . rawurlencode($cur['order_no']))) ?>" target="_blank" rel="noopener"><?= !empty($GLOBALS['config']['company']['vat_registered']) ? 'ใบกำกับภาษี' : 'ใบเสร็จ' ?></a>
          <a class="pill-link" href="<?= e($prodUrl) ?>#reviews">รีวิว</a>
          <a class="pill-link" href="<?= e(url('contact.php')) ?>">ติดต่อทีมงาน</a>
        </div>
        <?php if (!$file): ?><div class="lib-update"><strong>ไฟล์ยังดาวน์โหลดไม่ได้ชั่วคราว</strong><span>หากต้องการสอบถามหรือขอเงินคืน กรุณาติดต่อทีมงานพร้อมแจ้งเลขที่คำสั่งซื้อ <?= e($cur['order_no']) ?></span></div><?php endif; ?>
        <?php if ($cur['has_update'] && $file): ?>
          <div class="lib-update"><strong>มีเวอร์ชันใหม่</strong><span>ผู้ขายอัปเดตเป็นเวอร์ชัน <?= (int) $file['version'] ?> เมื่อ <?= e(thai_date($file['approved_at'])) ?> หลังจากที่คุณดาวน์โหลดครั้งล่าสุด</span></div>
        <?php endif; ?>
        <dl class="lib-info">
          <?php if ($file): ?>
            <div><dt>ชื่อไฟล์</dt><dd><?= e($file['file_name']) ?></dd></div>
            <div><dt>เวอร์ชัน</dt><dd><?= (int) $file['version'] ?> · <?= e(thai_date($file['created_at'])) ?></dd></div>
          <?php endif; ?>
          <div><dt>ผู้ขาย</dt><dd><?= e($cur['seller_name']) ?></dd></div>
          <div><dt>สิทธิ์การใช้งาน</dt><dd><?= e(Shop::LICENSE_LABELS[$cur['license_type']]) ?></dd></div>
          <div><dt>คำสั่งซื้อ</dt><dd><?= e($cur['order_no']) ?></dd></div>
          <div><dt>วันที่ซื้อ</dt><dd><?= e(thai_date($cur['paid_at'])) ?></dd></div>
        </dl>
      </article>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
