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
<section class="page-hero page-hero-center dir-hero da-hero">
  <div class="container">
    <nav class="breadcrumb" aria-label="เส้นทาง"><a href="<?= e(url('')) ?>">หน้าแรก</a><span aria-hidden="true">›</span><span>ร้านไฟล์บัญชี</span></nav>
    <h1><?= e($heading) ?></h1>
    <p>ไฟล์ Excel และ Template งานบัญชีพร้อมใช้ จากนักบัญชีตัวจริง ทุกไฟล์ผ่านการตรวจสอบก่อนวางขาย</p>
  </div>
</section>

<?php // โครงเดียวกับ accountants.php: site.js กรองและเปลี่ยนหน้าให้โดยไม่โหลดทั้งหน้า ?>
<div class="container">
  <form class="search-bar dir-search shop-search" method="get">
    <label class="search-field"><span>ค้นหา</span>
      <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="เช่น เงินเดือน, ภ.พ.30, ค่าเสื่อม" aria-label="คำค้นหา"></label>
    <label class="search-field"><span>ราคา</span>
      <select name="free" aria-label="ราคา" data-autosubmit>
        <option value="">ทุกราคา</option>
        <option value="1" <?= $filters['free'] ? 'selected' : '' ?>>ฟรีเท่านั้น</option>
      </select></label>
    <label class="search-field"><span>เรียงตาม</span>
      <select name="sort" aria-label="เรียงตาม" data-autosubmit>
        <option value="">ขายดี</option>
        <option value="new" <?= $filters['sort'] === 'new' ? 'selected' : '' ?>>มาใหม่</option>
        <option value="rating" <?= $filters['sort'] === 'rating' ? 'selected' : '' ?>>คะแนนรีวิว</option>
        <option value="price_asc" <?= $filters['sort'] === 'price_asc' ? 'selected' : '' ?>>ราคาต่ำ → สูง</option>
        <option value="price_desc" <?= $filters['sort'] === 'price_desc' ? 'selected' : '' ?>>ราคาสูง → ต่ำ</option>
      </select></label>
    <input type="hidden" name="category" value="<?= $filters['category'] ?: '' ?>">
    <button class="btn btn-primary">ค้นหา</button>
  </form>

  <nav class="work-tabs shop-cats" aria-label="หมวดหมู่">
    <a href="<?= e($link(['category' => null])) ?>"<?= !$filters['category'] ? ' class="active" aria-current="true"' : '' ?>>ทั้งหมด</a>
    <?php foreach ($categories as $c): $on = (int) $c['id'] === $filters['category']; if (!(int) $c['n'] && !$on) continue; ?>
      <a href="<?= e($link(['category' => $c['id']])) ?>"<?= $on ? ' class="active" aria-current="true"' : '' ?>><?= e($c['name']) ?> <span><?= (int) $c['n'] ?></span></a>
    <?php endforeach; ?>
  </nav>

  <div class="result-bar">
    <span role="status">พบ <strong class="count-up" data-count="<?= (int) $result['total'] ?>"><?= number_format($result['total']) ?></strong> ไฟล์</span>
    <span class="filter-chips">
      <?php foreach (array_filter(['q' => $filters['q'] !== '' ? '“' . $filters['q'] . '”' : null, 'free' => $filters['free'] ? 'ฟรีเท่านั้น' : null]) as $k => $label): ?>
        <a class="filter-chip" href="<?= e($link([$k => null])) ?>" title="ล้างตัวกรองนี้"><?= e($label) ?> <span aria-hidden="true">×</span></a>
      <?php endforeach; ?>
    </span>
  </div>

  <div class="dir-results">
  <?php if (!$result['rows']): ?>
    <div class="card empty">
      <p>ยังไม่พบไฟล์ตามเงื่อนไขนี้</p>
      <p class="muted small">ลองเลือกหมวด "ทั้งหมด" หรือเปลี่ยนคำค้นหา</p>
      <a class="btn btn-sm btn-outline" href="<?= e(url('account/products.php')) ?>">เป็นนักบัญชี? ลงขายไฟล์</a>
    </div>
  <?php else: ?>
    <div class="acc-grid">
      <?php foreach ($result['rows'] as $pi => $p) require APP_ROOT . '/src/views/product_card.php'; ?>
    </div>

    <?php if ($result['pages'] > 1): ?>
      <nav class="pager" aria-label="หน้า">
        <?php for ($i = 1; $i <= $result['pages']; $i++): ?>
          <a href="<?= e($link(['page' => $i > 1 ? $i : null])) ?>" class="<?= $i === $result['page'] ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</div>

<section class="section band">
  <div class="container band-inner join-band">
    <div class="band-text rv" style="--i:0">
      <h2>มีไฟล์ดี ๆ<br>อยากขาย?</h2>
      <p>เปลี่ยนไฟล์ Excel ที่ใช้ทำงานทุกวันให้เป็นรายได้ ตั้งราคาเอง ได้รับเงินโอนเข้าบัญชีทุกรอบ</p>
      <a class="btn btn-primary btn-lg" href="<?= e(url('account/products.php')) ?>">เริ่มขายไฟล์</a>
    </div>
    <ul class="join-steps da-steps">
      <li class="rv" style="--i:1"><span class="step-no">1</span><div><strong>อัปโหลดไฟล์และภาพตัวอย่าง</strong><span>Excel, Word, PDF หรือ ZIP</span></div></li>
      <li class="rv" style="--i:2"><span class="step-no">2</span><div><strong>ทีมงานตรวจสอบ</strong><span>ตรวจไฟล์และ Macro ก่อนวางขาย</span></div></li>
      <li class="rv" style="--i:3"><span class="step-no">3</span><div><strong>รับรายได้</strong><span>โอนเข้าบัญชีพร้อมหนังสือรับรอง 50 ทวิ</span></div></li>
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
