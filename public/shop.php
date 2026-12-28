<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$categories = Shop::categories();
$catById = array_column($categories, null, 'id');
$filters = [
    'q'        => str_limit(input('q'), 100),
    'category' => isset($catById[(int) input('category')]) ? (int) input('category') : 0,
    'sort'     => in_array(input('sort'), ['new', 'price_asc', 'price_desc', 'rating'], true) ? input('sort') : '',
    'free'     => input('free') === '1' ? '1' : '',
];
$result = Shop::search($filters, (int) input('page', '1'));

$heading = $filters['category'] ? $catById[$filters['category']]['name'] : 'ร้านไฟล์บัญชี';
$pageTitle = $heading . ' – ไฟล์ Excel และ Template งานบัญชีพร้อมใช้';
$pageDescription = 'ซื้อไฟล์ Excel และ Template งานบัญชีพร้อมใช้จากนักบัญชีมืออาชีพ: เงินเดือน ประกันสังคม VAT หัก ณ ที่จ่าย งบการเงิน ทะเบียนทรัพย์สิน';
$activeNav = 'shop';

$link = fn(array $over) => url('shop.php') . '?' . http_build_query(array_filter(array_merge($filters, ['page' => null], $over)));

require APP_ROOT . '/src/views/layout_top.php';
?>
<div data-swap-root>
<section class="page-hero page-hero-center">
  <div class="container">
    <nav class="breadcrumb" aria-label="เส้นทาง"><a href="<?= e(url('')) ?>">หน้าแรก</a><span aria-hidden="true">›</span>
      <?php if ($filters['category']): ?><a href="<?= e(url('shop.php')) ?>">ร้านไฟล์บัญชี</a><span aria-hidden="true">›</span><?php endif; ?>
      <span><?= e($heading) ?></span></nav>
    <h1><?= e($heading) ?></h1>
    <p>ไฟล์ Excel และ Template งานบัญชีพร้อมใช้ จากนักบัญชีตัวจริง ทุกไฟล์ผ่านการตรวจสอบก่อนวางขาย</p>
  </div>
</section>

<form class="shop-toolbar" method="get" data-swap>
  <div class="container shop-toolbar-inner">
    <?php if ($filters['category']): ?><input type="hidden" name="category" value="<?= (int) $filters['category'] ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="ค้นหาไฟล์ เช่น เงินเดือน, ภ.พ.30, ค่าเสื่อม" aria-label="ค้นหา">
    <button class="btn btn-primary">ค้นหา</button>
    <span class="toolbar-sep" aria-hidden="true"></span>
    <span class="toolbar-count">พบ <strong><?= number_format($result['total']) ?></strong> ไฟล์</span>
    <label class="check small"><input type="checkbox" name="free" value="1" <?= $filters['free'] ? 'checked' : '' ?> data-autosubmit> ฟรีเท่านั้น</label>
    <label class="toolbar-sort">เรียงตาม
      <select name="sort" aria-label="เรียงตาม" data-autosubmit>
        <option value="">ขายดี</option>
        <option value="new" <?= $filters['sort'] === 'new' ? 'selected' : '' ?>>มาใหม่</option>
        <option value="rating" <?= $filters['sort'] === 'rating' ? 'selected' : '' ?>>คะแนนรีวิว</option>
        <option value="price_asc" <?= $filters['sort'] === 'price_asc' ? 'selected' : '' ?>>ราคาต่ำ → สูง</option>
        <option value="price_desc" <?= $filters['sort'] === 'price_desc' ? 'selected' : '' ?>>ราคาสูง → ต่ำ</option>
      </select></label>
  </div>
</form>

<div class="container">
  <nav class="cat-chips" data-swap aria-label="หมวดหมู่">
    <a href="<?= e($link(['category' => null])) ?>" class="<?= !$filters['category'] ? 'active' : '' ?>">ทั้งหมด</a>
    <?php foreach ($categories as $c): if (!(int) $c['n'] && (int) $c['id'] !== $filters['category']) continue; ?>
      <a href="<?= e($link(['category' => $c['id']])) ?>" class="<?= (int) $c['id'] === $filters['category'] ? 'active' : '' ?>"><?= e($c['name']) ?> <span><?= (int) $c['n'] ?></span></a>
    <?php endforeach; ?>
  </nav>

  <?php if (!$result['rows']): ?>
    <div class="card empty">
      <p>ยังไม่มีไฟล์ในหมวดนี้</p>
      <p class="muted small">เป็นนักบัญชี? <a class="pill-link" href="<?= e(url('account/products.php')) ?>">ลงขายไฟล์แรกของคุณ</a></p>
    </div>
  <?php else: ?>
    <div class="prod-grid prod-grid-4">
      <?php foreach ($result['rows'] as $p) require APP_ROOT . '/src/views/product_card.php'; ?>
    </div>
    <?php if ($result['pages'] > 1): ?>
      <nav class="pager pager-square" data-swap aria-label="หน้า">
        <?php for ($i = 1; $i <= $result['pages']; $i++): ?>
          <a href="<?= e($link(['page' => $i > 1 ? $i : null])) ?>" class="<?= $i === $result['page'] ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($result['page'] < $result['pages']): ?><a href="<?= e($link(['page' => $result['page'] + 1])) ?>" class="wide">ถัดไป</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</div>
</div>

<section class="section band">
  <div class="container band-inner join-band">
    <div class="band-text">
      <h2>มีไฟล์ดี ๆ<br>อยากขาย?</h2>
      <p>เปลี่ยนไฟล์ Excel ที่ใช้ทำงานทุกวันให้เป็นรายได้ ตั้งราคาเอง ได้รับเงินโอนเข้าบัญชีทุกรอบ</p>
      <a class="btn btn-primary btn-lg" href="<?= e(url('account/products.php')) ?>">เริ่มขายไฟล์</a>
    </div>
    <ul class="join-steps">
      <li><span class="step-no">1</span><div><strong>อัปโหลดไฟล์และภาพตัวอย่าง</strong><span>Excel, Word, PDF หรือ ZIP</span></div></li>
      <li><span class="step-no">2</span><div><strong>ทีมงานตรวจสอบ</strong><span>ตรวจไฟล์และ Macro ก่อนวางขาย</span></div></li>
      <li><span class="step-no">3</span><div><strong>รับรายได้</strong><span>โอนเข้าบัญชีพร้อมหนังสือรับรอง 50 ทวิ</span></div></li>
    </ul>
  </div>
</section>

<section class="features">
  <div class="container features-grid">
    <div><strong>ไฟล์ผ่านการตรวจสอบ</strong><span>ทีมงานตรวจทุกไฟล์ก่อนวางขาย</span></div>
    <div><strong>ชำระเงินปลอดภัย</strong><span>พร้อมเพย์ และบัตรเครดิต</span></div>
    <div><strong>ดาวน์โหลดทันที</strong><span>ได้ไฟล์หลังชำระเงินเสร็จ</span></div>
    <div><strong>ดาวน์โหลดซ้ำได้</strong><span>สูงสุด <?= (int) $GLOBALS['config']['shop']['max_downloads'] ?> ครั้งต่อไฟล์</span></div>
  </div>
</section>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
