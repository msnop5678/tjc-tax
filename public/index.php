<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$pageTitle = $GLOBALS['config']['app_name'] . ' – คำนวณภาษีฟรี หานักบัญชี และไฟล์ Excel งานบัญชี';
$pageDescription = 'คำนวณภาษีเงินได้บุคคลธรรมดาฟรี หาสำนักงานบัญชีใกล้คุณ และซื้อขายไฟล์ Template งานบัญชีจากนักบัญชีมืออาชีพ';
$activeNav = 'home';

$products = array_slice(Shop::search([])['rows'], 0, 6);
$accountants = array_slice(Accountants::search([])['rows'], 0, 3);

require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="hero">
  <div class="container hero-inner">
    <div class="hero-art hero-3d" aria-hidden="true">
      <?php
      // ภาพประกอบแบบ 3D: แท่งกราฟมีด้านข้าง/ด้านบน, ใบไม้แต่ละใบแกว่งไม่พร้อมกัน (ค่า --d = หน่วงเวลา, --t = ความยาวรอบ)
      $bars = [[258, 16, '#a9e5fa'], [280, 28, '#55c7f3'], [302, 38, '#087fc4'], [324, 24, '#55c7f3'], [346, 46, '#087fc4']];
      $leavesBack = [[-62, .55, 0], [-40, .8, .6], [-18, 1, 1.4], [0, 1.15, .3], [22, .95, 1.1], [45, .75, .8], [64, .55, 1.7]];
      $leavesFront = [[-28, .78, .9], [10, .92, .2], [34, .72, 1.5]];
      ?>
      <svg viewBox="0 0 520 380" xmlns="http://www.w3.org/2000/svg">
        <defs>
          <radialGradient id="h3-glow" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#ccefff"/><stop offset="1" stop-color="#ccefff" stop-opacity="0"/></radialGradient>
          <radialGradient id="h3-floor" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#69c8ed" stop-opacity=".55"/><stop offset="1" stop-color="#69c8ed" stop-opacity="0"/></radialGradient>
          <linearGradient id="h3-desk-top" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#9fddf5"/><stop offset="1" stop-color="#58bce5"/></linearGradient>
          <linearGradient id="h3-desk-front" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#268dc4"/><stop offset="1" stop-color="#12689e"/></linearGradient>
          <linearGradient id="h3-leg" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#4aadd7"/><stop offset="1" stop-color="#176c9e"/></linearGradient>
          <linearGradient id="h3-lid" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#565656"/><stop offset="1" stop-color="#262626"/></linearGradient>
          <linearGradient id="h3-screen" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#eaf8ff"/></linearGradient>
          <linearGradient id="h3-base" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#6a6a6a"/><stop offset="1" stop-color="#3c3c3c"/></linearGradient>
          <linearGradient id="h3-mug" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ffffff"/><stop offset=".55" stop-color="#eefaff"/><stop offset="1" stop-color="#b9e5f5"/></linearGradient>
          <linearGradient id="h3-pot" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#b9ecfb"/><stop offset=".5" stop-color="#7bd4f1"/><stop offset="1" stop-color="#37a7d4"/></linearGradient>
          <linearGradient id="h3-rim" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#d6f4fd"/><stop offset="1" stop-color="#6bc8e8"/></linearGradient>
          <linearGradient id="h3-leaf-d" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#86a86c"/><stop offset=".5" stop-color="#6f915a"/><stop offset="1" stop-color="#54733f"/></linearGradient>
          <linearGradient id="h3-leaf-l" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#b3cd98"/><stop offset=".5" stop-color="#93b479"/><stop offset="1" stop-color="#72945b"/></linearGradient>
          <linearGradient id="h3-glint" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".5" stop-color="#fff" stop-opacity=".75"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>
          <filter id="h3-soft" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="6"/></filter>
          <clipPath id="h3-screen-clip"><rect x="246" y="136" width="118" height="70" rx="2"/></clipPath>
          <path id="h3-leaf" d="M0 0 C-13 -22 -12 -58 0 -92 C12 -58 13 -22 0 0Z"/>
        </defs>

        <!-- แสงด้านหลัง + เงาพื้น -->
        <circle class="h3-lyr" style="--z:-14" cx="320" cy="170" r="165" fill="url(#h3-glow)"/>
        <ellipse cx="275" cy="306" rx="245" ry="20" fill="url(#h3-floor)"/>

        <!-- เอกสารลอยบนผนัง (ชั้นหลังสุด ขยับมากสุดตามเมาส์) -->
        <g class="h3-lyr" style="--z:-10"><g class="h3-float">
          <rect x="400" y="66" width="92" height="116" rx="5" fill="#176c9e" opacity=".18" filter="url(#h3-soft)"/>
          <g transform="rotate(4 432 110)">
            <rect x="392" y="56" width="92" height="116" rx="5" fill="#d5effa"/>
            <rect x="386" y="50" width="92" height="116" rx="5" fill="#fff"/>
            <rect x="398" y="64" width="68" height="8" rx="2" fill="#d8f1fb"/>
            <rect x="398" y="80" width="48" height="6" rx="2" fill="#e6f7fd"/>
            <rect x="398" y="92" width="58" height="6" rx="2" fill="#e6f7fd"/>
            <path class="h3-draw" d="M402 150 L418 128 L432 138 L450 114 L466 122" fill="none" stroke="#087fc4" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" pathLength="100"/>
            <circle class="h3-dot" cx="466" cy="122" r="4" fill="#087fc4"/>
          </g>
        </g></g>

        <!-- โต๊ะ (ขาหลัง → ท็อป → ขาหน้า) -->
        <g class="h3-lyr" style="--z:-3">
          <rect x="226" y="236" width="7" height="58" fill="#176c9e"/>
          <rect x="426" y="236" width="7" height="58" fill="#176c9e"/>
          <polygon points="206,222 458,222 446,236 194,236" fill="url(#h3-desk-top)"/>
          <rect x="194" y="236" width="252" height="11" rx="2" fill="url(#h3-desk-front)"/>
          <rect x="208" y="247" width="10" height="56" rx="2" fill="url(#h3-leg)"/>
          <rect x="420" y="247" width="10" height="56" rx="2" fill="url(#h3-leg)"/>
          <ellipse cx="213" cy="304" rx="12" ry="3" fill="#459dca" opacity=".35"/>
          <ellipse cx="425" cy="304" rx="12" ry="3" fill="#459dca" opacity=".35"/>
        </g>

        <!-- แล็ปท็อป + กราฟแท่ง 3D -->
        <g class="h3-lyr" style="--z:-2">
          <ellipse cx="306" cy="225" rx="92" ry="5" fill="#6b5330" opacity=".22"/>
          <polygon points="372,130 378,134 378,216 372,214" fill="#1b1b1b"/>
          <rect x="238" y="128" width="134" height="86" rx="6" fill="url(#h3-lid)"/>
          <rect x="246" y="136" width="118" height="70" rx="2" fill="url(#h3-screen)"/>
          <line x1="252" y1="198" x2="358" y2="198" stroke="#ccecf8" stroke-width="1"/>
          <?php foreach ($bars as $i => [$x, $h, $c]): $t = 198 - $h; ?>
            <g class="h3-bar" style="--d:<?= $i * .35 ?>s">
              <polygon points="<?= "$x,198 $x,$t " . ($x + 4) . ',' . ($t - 3) . ' ' . ($x + 16) . ',' . ($t - 3) . ' ' . ($x + 16) . ',195 ' . ($x + 12) . ',198' ?>" fill="<?= $c ?>"/>
              <polygon points="<?= ($x + 12) . ",$t " . ($x + 16) . ',' . ($t - 3) . ' ' . ($x + 16) . ',195 ' . ($x + 12) . ',198' ?>" fill="#000" opacity=".2"/>
              <polygon points="<?= "$x,$t " . ($x + 4) . ',' . ($t - 3) . ' ' . ($x + 16) . ',' . ($t - 3) . ' ' . ($x + 12) . ",$t" ?>" fill="#fff" opacity=".45"/>
            </g>
          <?php endforeach; ?>
          <g clip-path="url(#h3-screen-clip)"><rect class="h3-glint" x="200" y="120" width="34" height="110" fill="url(#h3-glint)" transform="skewX(-20)"/></g>
          <polygon points="230,214 380,214 394,224 216,224" fill="url(#h3-base)"/>
          <polygon points="262,216 348,216 352,220 258,220" fill="#2e2e2e" opacity=".5"/>
          <rect x="216" y="224" width="178" height="4" rx="1.5" fill="#1d1d1d"/>
        </g>

        <!-- เครื่องคิดเลข (กล่อง 3D) -->
        <g class="h3-lyr" style="--z:-1"><g class="h3-bob">
          <ellipse cx="424" cy="223" rx="24" ry="3.5" fill="#6b5330" opacity=".25"/>
          <polygon points="403,182 409,176 446,176 440,182" fill="#eaf8ff"/>
          <polygon points="440,182 446,176 446,216 440,222" fill="#bae5f5"/>
          <rect x="402" y="182" width="38" height="40" rx="3" fill="#fff"/>
          <rect x="407" y="187" width="28" height="9" rx="2" fill="#d9f2fb"/>
          <g fill="#8ed4ed"><circle cx="411" cy="204" r="2.6"/><circle cx="421" cy="204" r="2.6"/><circle cx="431" cy="204" r="2.6"/><circle cx="411" cy="213" r="2.6"/><circle cx="421" cy="213" r="2.6"/></g>
          <circle cx="431" cy="213" r="2.6" fill="#087fc4"/>
        </g></g>

        <!-- แก้วกาแฟ + ไอร้อน -->
        <g class="h3-lyr" style="--z:1">
          <g fill="none" stroke="#d6c3a2" stroke-width="2.4" stroke-linecap="round">
            <path class="h3-steam" style="--d:0s" d="M214 190 q-4 -7 0 -14 q4 -7 0 -14"/>
            <path class="h3-steam" style="--d:1.1s" d="M221 192 q-4 -7 0 -14 q4 -7 0 -14"/>
            <path class="h3-steam" style="--d:2.2s" d="M228 190 q-4 -7 0 -14 q4 -7 0 -14"/>
          </g>
          <ellipse cx="221" cy="225" rx="15" ry="3" fill="#6b5330" opacity=".25"/>
          <path d="M232 202 q11 0 11 9 t-11 9" fill="none" stroke="#e3d7c3" stroke-width="3.5"/>
          <path d="M210 196 v26 a11 3 0 0 0 22 0 v-26z" fill="url(#h3-mug)"/>
          <ellipse cx="221" cy="196" rx="11" ry="3" fill="#f3ece0"/>
          <ellipse cx="221" cy="196.6" rx="9" ry="2.2" fill="#6b4a2b"/>
        </g>

        <!-- ต้นไม้ในกระถาง (ชั้นหน้าสุด) -->
        <g class="h3-lyr" style="--z:4">
          <ellipse cx="124" cy="302" rx="52" ry="7" fill="#6b5330" opacity=".22"/>
          <?php foreach ([[$leavesBack, 'd'], [$leavesFront, 'l']] as [$leaves, $tone]): foreach ($leaves as [$deg, $sc, $dl]): ?>
            <g class="h3-leaf" style="--d:-<?= $dl ?>s;--t:<?= 5 + $dl ?>s"><g transform="translate(124 242) rotate(<?= $deg ?>) scale(<?= $sc ?>)">
              <use href="#h3-leaf" fill="url(#h3-leaf-<?= $tone ?>)"/>
              <path d="M0 -4 Q-1.5 -46 0 -86" fill="none" stroke="#fff" stroke-opacity=".28" stroke-width="1.6"/>
            </g></g>
          <?php endforeach; endforeach; ?>
          <path d="M88 248 L160 248 L151 300 Q124 306 97 300Z" fill="url(#h3-pot)"/>
          <rect x="80" y="236" width="88" height="14" rx="4" fill="url(#h3-rim)"/>
          <ellipse cx="124" cy="237" rx="42" ry="4.5" fill="#7a5a38"/>
          <path d="M96 260 Q124 266 152 260" fill="none" stroke="#fff" stroke-opacity=".25" stroke-width="2"/>
        </g>
      </svg>
    </div>
    <div class="hero-card hc">
      <span class="hc-coin hc-coin-1" aria-hidden="true"><span>฿</span></span>
      <span class="hc-coin hc-coin-2" aria-hidden="true"><span>฿</span></span>
      <span class="hc-badge hc-in" style="--i:1"><span class="hc-dot" aria-hidden="true"></span>ฟรี</span>
      <h1 class="hc-title">
        <span class="hc-mask"><span class="hc-in" style="--i:2">คำนวณภาษี</span></span>
        <span class="hc-l2"><span class="hc-mask"><span class="hc-in hc-accent nowrap" style="--i:3">วางแผนลดหย่อน</span></span><svg class="hc-swash" viewBox="0 0 300 18" preserveAspectRatio="none" aria-hidden="true"><path d="M4 13 C 70 4, 190 2, 296 10" pathLength="100"/></svg></span>
      </h1>
      <p class="hc-lead hc-in" style="--i:4">รู้ทันทีว่าต้องจ่ายภาษีเท่าไร ได้คืนเท่าไร และควรซื้อกองทุนหรือประกันเพิ่มเท่าไรจึงคุ้มที่สุด ตามอัตราภาษีปีล่าสุด</p>
      <div class="hc-in" style="--i:5">
        <a class="btn btn-primary btn-lg hc-cta" href="<?= e(url('tax-calculator.php')) ?>">เริ่มคำนวณภาษี<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-head rv" style="--i:0">
      <h2>เลือกบริการที่ต้องการ</h2>
      <p>ครบทุกเรื่องบัญชีและภาษี ตั้งแต่คำนวณเอง ไปจนถึงหามืออาชีพช่วยดูแล</p>
    </div>
    <div class="range-grid">
      <a class="range-item rv" style="--i:1" href="<?= e(url('tax-calculator.php')) ?>">
        <span class="range-art tone-1 tilt" aria-hidden="true">
          <!-- เครื่องคิดเลข: ปุ่มถูกกดไล่ทีละปุ่ม ตัวเลขบนจอเปลี่ยน -->
          <svg class="rs-calc" viewBox="0 0 64 64" width="88" height="88" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <rect x="14" y="6" width="36" height="52" rx="5"/>
            <rect x="20" y="12" width="24" height="10" rx="2"/>
            <rect class="rs-digit" x="27" y="15.5" width="14" height="3" rx="1.5" fill="currentColor" stroke="none"/>
            <?php foreach ([[24, 31], [32, 31], [40, 31], [24, 40], [32, 40], [40, 40], [24, 49]] as $i => [$cx, $cy]): ?>
              <circle class="rs-key" style="--i:<?= $i ?>" cx="<?= $cx ?>" cy="<?= $cy ?>" r="2.5"/>
            <?php endforeach; ?>
            <path class="rs-key rs-eq" style="--i:7" d="M30 49h12"/>
          </svg>
        </span>
        <h3>คำนวณภาษี</h3>
        <span class="muted small">วางแผนลดหย่อนฟรี</span>
        <span class="range-go">เริ่มเลย <span aria-hidden="true">→</span></span>
      </a>
      <a class="range-item rv" style="--i:2" href="<?= e(url('accountants.php')) ?>">
        <span class="range-art tone-2 tilt" aria-hidden="true">
          <!-- นักบัญชี: สองคนขยับสลับกันเหมือนคุยงาน + ป้ายยืนยันเด้งขึ้น -->
          <svg class="rs-people" viewBox="0 0 64 64" width="88" height="88" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <g class="rs-p1"><circle cx="24" cy="20" r="8"/><path d="M8 50c0-9 7-15 16-15s16 6 16 15"/></g>
            <g class="rs-p2"><circle cx="44" cy="24" r="6"/><path d="M40 37c9-1 16 4 16 13"/></g>
            <g class="rs-bubble"><path d="M33 9h12a3 3 0 0 1 3 3v5a3 3 0 0 1-3 3h-7l-4 3v-3a3 3 0 0 1-1-2v-6a3 3 0 0 1 3-3z" fill="#fff" stroke-width="1.6"/><circle cx="36.5" cy="14.5" r="1" fill="currentColor" stroke="none"/><circle cx="40" cy="14.5" r="1" fill="currentColor" stroke="none"/><circle cx="43.5" cy="14.5" r="1" fill="currentColor" stroke="none"/></g>
            <g class="rs-check"><circle cx="54" cy="12" r="6.5" fill="currentColor" stroke="none"/><path d="M51 12l2.2 2.2 4-4.2" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/></g>
          </svg>
        </span>
        <h3>หานักบัญชี</h3>
        <span class="muted small">สำนักงานบัญชีทั่วประเทศ</span>
        <span class="range-go">ค้นหา <span aria-hidden="true">→</span></span>
      </a>
      <a class="range-item rv" style="--i:3" href="<?= e(url('shop.php')) ?>">
        <span class="range-art tone-3 tilt" aria-hidden="true">
          <!-- ตาราง Excel: ช่องถูกกรอกข้อมูลไล่ทีละช่อง -->
          <svg class="rs-sheet" viewBox="0 0 64 64" width="88" height="88" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="9" y="11" width="46" height="10" fill="currentColor" opacity=".14" stroke="none"/>
            <?php $n = 0; foreach ([23, 35, 47] as $y) foreach ([9, 25, 41] as $x): ?>
              <rect class="rs-cell" style="--i:<?= $n++ ?>" x="<?= $x + 1.5 ?>" y="<?= $y + 1.5 ?>" width="11" height="7" rx="1" fill="currentColor" stroke="none"/>
            <?php endforeach; ?>
            <rect x="8" y="10" width="48" height="44" rx="4"/>
            <path d="M8 22h48M8 34h48M8 46h48M24 10v44M40 10v44"/>
          </svg>
        </span>
        <h3>ร้านไฟล์บัญชี</h3>
        <span class="muted small">Template Excel พร้อมใช้</span>
        <span class="range-go">เลือกดูไฟล์ <span aria-hidden="true">→</span></span>
      </a>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-head rv" style="--i:0">
      <h2>ไฟล์งานบัญชียอดนิยม</h2>
      <p>ไฟล์ Excel และ Template พร้อมใช้ ทีมงานตรวจทุกไฟล์ก่อนวางขาย</p>
    </div>
    <?php if (!$products): ?>
      <div class="card empty"><p class="muted">ยังไม่มีไฟล์วางขาย</p></div>
    <?php else: ?>
      <div class="acc-grid home-files">
        <?php foreach ($products as $pi => $p) require APP_ROOT . '/src/views/product_card.php'; ?>
      </div>
      <div class="center"><a class="btn btn-outline" href="<?= e(url('shop.php')) ?>">ดูไฟล์ทั้งหมด</a></div>
    <?php endif; ?>
  </div>
</section>

<?php if ($accountants): ?>
<section class="section band">
  <div class="container band-inner">
    <div class="band-text">
      <h2>สำนักงานบัญชี<br>ที่ไว้ใจได้</h2>
      <p>ค้นหาตามจังหวัดและบริการ ดูรีวิวจากลูกค้าจริง แล้วติดต่อขอใบเสนอราคาได้ทันที ไม่มีค่าใช้จ่าย</p>
      <a class="btn btn-primary btn-lg" href="<?= e(url('accountants.php')) ?>">ค้นหานักบัญชี</a>
    </div>
    <div class="band-cards">
      <?php foreach ($accountants as $a): ?>
        <a class="acc-tile" href="<?= e(url('accountant.php?slug=' . rawurlencode($a['slug']))) ?>">
          <span class="acc-avatar lg" aria-hidden="true"><?= e(mb_substr($a['office_name'], 0, 1)) ?></span>
          <span class="acc-tile-body">
            <span class="muted small"><?= e($a['province']) ?><?= $a['is_verified'] ? ' · ✓ ยืนยันตัวตน' : '' ?></span>
            <strong><?= e(str_limit($a['office_name'], 40)) ?></strong>
            <?php if ($a['rating_count'] > 0): ?><span class="small"><span class="stars">★</span> <?= number_format((float) $a['rating_avg'], 1) ?> (<?= (int) $a['rating_count'] ?>)</span><?php endif; ?>
          </span>
          <span class="acc-tile-arrow" aria-hidden="true">→</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="features">
  <div class="container features-grid">
    <div><strong>คำนวณภาษีฟรี</strong><span>อัปเดตตามกฎหมายปีล่าสุด</span></div>
    <div><strong>ชำระเงินปลอดภัย</strong><span>พร้อมเพย์ และบัตรเครดิต</span></div>
    <div><strong>ดาวน์โหลดทันที</strong><span>ได้ไฟล์หลังชำระเงินเสร็จ</span></div>
    <div><strong>ผู้ขายยืนยันตัวตน</strong><span>ทุกไฟล์ผ่านการตรวจก่อนขาย</span></div>
  </div>
</section>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
