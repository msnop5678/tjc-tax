<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$filters = [
    'q'        => str_limit(input('q'), 100),
    'province' => in_array(input('province'), thai_provinces(), true) ? input('province') : '',
    'service'  => (int) input('service'),
    'position' => (int) input('position'),
    'work'     => isset(Providers::WORK_TYPES[input('work')]) && input('work') !== 'both' ? input('work') : '',
];
$services = Accountants::services();
$serviceNames = array_column($services, 'name', 'id');
if (!isset($serviceNames[$filters['service']])) $filters['service'] = 0;
$positions = Providers::positions();
$positionNames = array_column($positions, 'name', 'id');
if (!isset($positionNames[$filters['position']])) $filters['position'] = 0;
$workTabs = ['' => 'ทั้งหมด', 'freelance' => 'รับงานฟรีแลนซ์', 'fulltime' => 'หางานประจำ (Full-time)'];

$result = Accountants::search($filters, (int) input('page', '1'));
$fromTax = input('from') === 'tax';   // มาจากโปรแกรมคำนวณภาษี: ส่งต่อไปถึงฟอร์มติดต่อ

// หัวข้อหน้าเปลี่ยนตามตัวกรอง (ช่วย SEO เช่น "สำนักงานบัญชี เชียงใหม่")
$heading = 'สำนักงานบัญชี';
if ($filters['service']) $heading = $serviceNames[$filters['service']];
if ($filters['position']) $heading = 'นักบัญชี: ' . $positionNames[$filters['position']];
if ($filters['work'] === 'freelance') $heading .= ' (ฟรีแลนซ์)';
if ($filters['work'] === 'fulltime') $heading .= ' (งานประจำ)';
if ($filters['province']) $heading .= ' ' . $filters['province'];
$pageTitle = $heading . ' – หานักบัญชีใกล้คุณ';
$pageDescription = 'รวมสำนักงานบัญชี ผู้สอบบัญชี และที่ปรึกษาภาษี' . ($filters['province'] ? 'ใน' . $filters['province'] : 'ทั่วประเทศ') . ' เปรียบเทียบบริการ ราคา และรีวิว ติดต่อได้ทันที';
$activeNav = 'accountants';

function page_link(array $filters, int $page): string
{
    $q = array_filter($filters + ['page' => $page > 1 ? $page : null]);
    return url('accountants.php') . ($q ? '?' . http_build_query($q) : '');
}

require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero page-hero-center dir-hero da-hero">
  <div class="container">
    <nav class="breadcrumb" aria-label="เส้นทาง"><a href="<?= e(url('')) ?>">หน้าแรก</a><span aria-hidden="true">›</span><span>หานักบัญชี</span></nav>
    <h1><?= e($heading) ?></h1>
    <p>ค้นหาสำนักงานบัญชีและผู้สอบบัญชีตามจังหวัดและบริการ ติดต่อได้โดยตรง ไม่มีค่าใช้จ่าย</p>
  </div>
</section>

<div class="container">
  <form class="search-bar dir-search" method="get">
    <?php if ($fromTax): ?><input type="hidden" name="from" value="tax"><?php endif; ?>
    <label class="search-field"><span>ค้นหา</span>
      <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="ชื่อสำนักงาน หรือ อำเภอ/เขต" aria-label="คำค้นหา"></label>
    <label class="search-field"><span>จังหวัด</span>
      <select name="province" aria-label="จังหวัด">
        <option value="">ทุกจังหวัด</option>
        <?php foreach (thai_provinces() as $p): ?>
          <option <?= $p === $filters['province'] ? 'selected' : '' ?>><?= e($p) ?></option>
        <?php endforeach; ?>
      </select></label>
    <label class="search-field"><span>บริการ</span>
      <select name="service" aria-label="บริการ">
        <option value="">ทุกบริการ</option>
        <?php foreach ($services as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === $filters['service'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select></label>
    <label class="search-field"><span>ตำแหน่ง / งานที่ทำ</span>
      <select name="position" aria-label="ตำแหน่ง">
        <option value="">ทุกตำแหน่ง</option>
        <?php foreach ($positions as $p): ?>
          <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $filters['position'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
        <?php endforeach; ?>
      </select></label>
    <input type="hidden" name="work" value="<?= e($filters['work']) ?>">
    <button class="btn btn-primary">ค้นหา</button>
  </form>

  <nav class="work-tabs" aria-label="รูปแบบงาน">
    <?php foreach ($workTabs as $wk => $wl): $on = $filters['work'] === $wk; ?>
      <a href="<?= e(page_link(['work' => $wk] + $filters + ($fromTax ? ['from' => 'tax'] : []), 1)) ?>" class="<?= $on ? 'active' : '' ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= e($wl) ?></a>
    <?php endforeach; ?>
  </nav>

  <div class="result-bar">
    <span role="status">พบ <strong class="count-up" data-count="<?= (int) $result['total'] ?>"><?= number_format($result['total']) ?></strong> สำนักงาน</span>
    <span class="filter-chips">
      <?php
      $chips = array_filter([
          'q'        => $filters['q'] !== '' ? '“' . $filters['q'] . '”' : null,
          'province' => $filters['province'] ?: null,
          'service'  => $filters['service'] ? $serviceNames[$filters['service']] : null,
          'position' => $filters['position'] ? $positionNames[$filters['position']] : null,
      ]);
      foreach ($chips as $k => $label):
          $rest = $filters; $rest[$k] = in_array($k, ['service', 'position'], true) ? 0 : ''; ?>
        <a class="filter-chip" href="<?= e(page_link($rest + ($fromTax ? ['from' => 'tax'] : []), 1)) ?>" title="ล้างตัวกรองนี้"><?= e($label) ?> <span aria-hidden="true">×</span></a>
      <?php endforeach; ?>
    </span>
  </div>

  <div class="dir-results">
  <?php if (!$result['rows']): ?>
    <div class="card empty">
      <p>ยังไม่พบสำนักงานบัญชีตามเงื่อนไขนี้</p>
      <p class="muted small">ลองเลือก "ทุกจังหวัด" หรือ "ทุกบริการ"</p>
      <a class="btn btn-sm btn-outline" href="<?= e(url('register.php?type=accountant')) ?>">เป็นนักบัญชี? ลงประกาศฟรี</a>
    </div>
  <?php else: ?>
    <div class="acc-grid">
      <?php foreach ($result['rows'] as $ai => $a): $tone = 1 + (crc32($a['slug']) % 3); ?>
        <a class="acc-card office-card rv tilt-card <?= $a['plan'] === 'premium' ? 'is-featured' : '' ?>" style="--i:<?= $ai % 3 ?>" href="<?= e(url('accountant.php?slug=' . rawurlencode($a['slug']) . ($fromTax ? '&from=tax' : ''))) ?>">
          <div class="acc-cover tone-<?= $tone ?>">
            <span class="acc-avatar xl" aria-hidden="true"><?= e(mb_substr($a['office_name'], 0, 1)) ?></span>
            <?php if ($a['plan'] === 'premium'): ?><span class="prod-badge new acc-pick">แนะนำ</span><?php endif; ?>
            <?php if ($a['is_verified']): ?><span class="acc-verified">✓ ยืนยันตัวตนแล้ว</span><?php endif; ?>
          </div>
          <div class="acc-body">
            <h2><?= e($a['office_name']) ?></h2>
            <div class="muted small acc-loc">📍 <?= e(trim(($a['district'] ? $a['district'] . ', ' : '') . $a['province'])) ?></div>
            <div class="acc-meta">
              <?php if ($a['rating_count'] > 0): ?>
                <span class="rating"><span class="stars">★</span> <?= number_format((float) $a['rating_avg'], 1) ?> <span class="muted small">(<?= (int) $a['rating_count'] ?> รีวิว)</span></span>
              <?php else: ?><span class="muted small">ยังไม่มีรีวิว</span><?php endif; ?>
              <span class="acc-licenses">
                <?php if ($a['is_verified'] && $a['license_cpa']): ?><span class="badge">CPA</span><?php endif; ?>
                <?php if ($a['is_verified'] && $a['license_ta']): ?><span class="badge">TA</span><?php endif; ?>
              </span>
            </div>
            <?php if ($a['work_type']): ?><div class="acc-work"><span class="work-badge work-<?= e($a['work_type']) ?>"><?= e(Providers::workLabel($a['work_type'])) ?></span><?php foreach (array_slice($a['position_names'], 0, 1) as $pn): ?><span class="pos-mini"><?= e($pn) ?></span><?php endforeach; ?><?php if (count($a['position_names']) > 1): ?><span class="pos-mini is-more">+<?= count($a['position_names']) - 1 ?></span><?php endif; ?></div><?php endif; ?>
            <?php if ($a['description']): ?><p class="muted small acc-desc"><?= e(str_limit($a['description'], 110)) ?></p><?php endif; ?>
            <div class="tags">
              <?php foreach (array_slice($a['service_names'], 0, 2) as $n): ?><span class="tag"><?= e($n) ?></span><?php endforeach; ?>
              <?php if (count($a['service_names']) > 2): ?><span class="tag is-more muted">+<?= count($a['service_names']) - 2 ?></span><?php endif; ?>
            </div>
            <span class="acc-more">ดูรายละเอียดและติดต่อ <span><?= arrow_icon() ?></span></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if ($result['pages'] > 1): ?>
      <nav class="pager" aria-label="หน้า">
        <?php for ($i = 1; $i <= $result['pages']; $i++): ?>
          <a href="<?= e(page_link($filters + ($fromTax ? ['from' => 'tax'] : []), $i)) ?>" class="<?= $i === $result['page'] ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</div>

<section class="section band">
  <div class="container band-inner join-band">
    <div class="band-text rv" style="--i:0">
      <h2>คุณเป็นนักบัญชีใช่ไหม?</h2>
      <p>ลงโปรไฟล์ฟรี รับงานฟรีแลนซ์ หางานประจำ หรือหาลูกค้าสำนักงาน — ผู้ว่าจ้างค้นหาตามตำแหน่งที่ต้องการเจอคุณทันที</p>
      <a href="<?= e(url(Auth::user() ? 'account/profile.php' : 'register.php?type=accountant')) ?>" class="btn btn-primary btn-lg">ลงประกาศฟรี</a>
    </div>
    <ul class="join-steps da-steps">
      <li class="rv" style="--i:1"><span class="step-no">1</span><div><strong>สมัครสมาชิก</strong><span>ใช้อีเมลเดียว ไม่มีค่าใช้จ่าย</span></div></li>
      <li class="rv" style="--i:2"><span class="step-no">2</span><div><strong>กรอกข้อมูลผู้ให้บริการ</strong><span>ฟรีแลนซ์ / ฟูลไทม์ ตำแหน่งที่ทำได้ บริการและราคา</span></div></li>
      <li class="rv" style="--i:3"><span class="step-no">3</span><div><strong>รับคำขอจากลูกค้า</strong><span>แจ้งเตือนทางอีเมลทันทีที่มีคนติดต่อ</span></div></li>
    </ul>
  </div>
</section>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
