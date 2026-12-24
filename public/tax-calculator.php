<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';


$rules = null;
$error = null;
try {
    $rules = TaxRules::load(Database::pdo());
    if ($rules === null) {
        $error = 'ยังไม่มีข้อมูลปีภาษีที่เปิดใช้งาน';
    }
} catch (Throwable $ex) {
    error_log('[tax-calculator] ' . $ex->getMessage());
    $error = 'เชื่อมต่อฐานข้อมูลไม่ได้ กรุณาลองใหม่ภายหลัง';
}

$year = $rules['year'] ?? null;

// บริการ "ยื่นภาษีบุคคลธรรมดา" สำหรับปุ่มหานักบัญชี
$taxServiceId = null;
if (!$error) {
    foreach (Accountants::services() as $s) {
        if (str_contains($s['name'], 'บุคคลธรรมดา')) { $taxServiceId = (int) $s['id']; break; }
    }
}
$pageTitle = 'โปรแกรมคำนวณภาษีเงินได้บุคคลธรรมดา' . ($year ? " ปี {$year}" : '') . ' ฟรี + วางแผนลดหย่อนภาษี';
$pageDescription = 'คำนวณภาษีเงินได้บุคคลธรรมดาออนไลน์ฟรี รู้ทันทีว่าต้องจ่ายภาษีเท่าไร ได้คืนเท่าไร และควรซื้อ SSF RMF Thai ESG หรือประกันเพิ่มเท่าไรเพื่อประหยัดภาษี';
$activeNav = 'tax';

// ประเภทเงินได้ที่ให้กรอก (นอกจากเงินเดือน)
$incomeFields = [
    '40(2)'  => ['ค่าจ้างฟรีแลนซ์ / ค่านายหน้า / เบี้ยประชุม', 'เงินได้ 40(2) หักค่าใช้จ่ายรวมกับเงินเดือน 50% ไม่เกิน 100,000'],
    '40(8)'  => ['ขายของออนไลน์ / ค้าขาย / ธุรกิจส่วนตัว', 'เงินได้ 40(8) หักค่าใช้จ่ายเหมา 60%'],
    '40(5)'  => ['ค่าเช่าบ้าน / อาคาร', 'เงินได้ 40(5) หักค่าใช้จ่ายเหมา 30%'],
    '40(6)x' => ['วิชาชีพอิสระ (บัญชี กฎหมาย วิศวะ สถาปัตย์)', 'เงินได้ 40(6) หักค่าใช้จ่ายเหมา 30%'],
    '40(6)'  => ['วิชาชีพอิสระ (แพทย์ / ประกอบโรคศิลปะ)', 'เงินได้ 40(6) หักค่าใช้จ่ายเหมา 60%'],
    '40(7)'  => ['รับเหมา (จัดหาวัสดุเอง)', 'เงินได้ 40(7) หักค่าใช้จ่ายเหมา 60%'],
    '40(3)'  => ['ค่าลิขสิทธิ์ / Royalty', 'เงินได้ 40(3) หักค่าใช้จ่าย 50% ไม่เกิน 100,000'],
];

// จัดกลุ่มค่าลดหย่อนสำหรับแสดงผล (รหัสใหม่ใน DB ที่ไม่ได้อยู่ในนี้จะไปอยู่กลุ่ม "อื่น ๆ" อัตโนมัติ)
$sections = [
    'family'    => ['title' => 'ครอบครัว', 'codes' => ['spouse', 'child', 'child_2nd_2561', 'prenatal', 'parent', 'disabled']],
    'insurance' => ['title' => 'ประกันสังคมและประกันภัย', 'codes' => ['social_security', 'life_ins', 'health_ins', 'parent_health_ins']],
    'saving'    => ['title' => 'กองทุนและการออม', 'codes' => ['pension_ins', 'pvd', 'rmf', 'ssf', 'nsf', 'thai_esg', 'thai_esgx_ltf']],
    'home'      => ['title' => 'ที่อยู่อาศัยและมาตรการรัฐ', 'codes' => ['home_loan', 'solar_rooftop', 'easy_ereceipt']],
    'donate'    => ['title' => 'เงินบริจาค', 'codes' => ['political', 'donation_edu', 'donation_general']],
    'other'     => ['title' => 'อื่น ๆ', 'codes' => ['social_enterprise']],
];
if ($rules) {
    // senior_exempt เป็นเงินได้ที่ได้รับยกเว้น แสดงในขั้นที่ 1 ไม่ใช่ค่าลดหย่อน
    $known = array_merge(['senior_exempt'], ...array_column($sections, 'codes'));
    foreach (array_keys($rules['deductions']) as $code) {
        if ($code !== 'personal' && !in_array($code, $known, true)) {
            $sections['other']['codes'][] = $code;
        }
    }
}

// เงื่อนไขสั้น ๆ ต่อท้ายเพดาน (รายการที่มักใช้สิทธิผิด)
$dedNotes = [
    'thai_esg'          => 'ซื้อภายในปี 2569 และถือครบตามเงื่อนไข',
    'thai_esgx_ltf'     => 'เฉพาะผู้ที่สับเปลี่ยน LTF เป็น ESGX ในปี 2568',
    'solar_rooftop'     => 'ตามเงื่อนไขมาตรการ: วันติดตั้ง เชื่อมต่อระบบไฟฟ้า และเอกสาร',
    'social_enterprise' => 'ลงทุนในวิสาหกิจเพื่อสังคมที่จดทะเบียนตามกฎหมาย',
];

function deduction_hint(array $r): string
{
    $parts = [];
    if ($r['per_unit']) {
        $parts[] = 'คนละ ' . number_format($r['max_amount']) . ' บาท';
        if ($r['max_units']) $parts[] = 'สูงสุด ' . $r['max_units'] . ' คน';
    } elseif ($r['max_amount'] !== null) {
        $parts[] = 'สูงสุด ' . number_format($r['max_amount']) . ' บาท';
    }
    if ($r['max_pct'] !== null) {
        $parts[] = 'ไม่เกิน ' . rtrim(rtrim(number_format($r['max_pct'], 2), '0'), '.') . '% ของ' . ($r['pct_base'] === 'salary' ? 'ค่าจ้าง' : 'เงินได้');
    }
    return implode(' · ', $parts);
}

require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero page-hero-center tc-hero">
  <div class="container">
    <nav class="breadcrumb" aria-label="เส้นทาง"><a href="<?= e(url('')) ?>">หน้าแรก</a><span aria-hidden="true">›</span><span>คำนวณภาษี</span></nav>
    <h1>คำนวณภาษีเงินได้บุคคลธรรมดา<?= $year ? ' ปีภาษี ' . e((string) $year) : '' ?></h1>
  </div>
</section>

<?php if ($error): ?>
  <div class="container"><div class="alert alert-error"><?= e($error) ?></div></div>
<?php else: ?>

<div class="container tax-mode-bar">
  <div class="tax-type-tabs" role="tablist" aria-label="ประเภทผู้คำนวณ">
    <button type="button" class="active" data-tax-mode="personal" role="tab" aria-selected="true">คำนวณภาษีบุคคลธรรมดา</button>
    <button type="button" data-tax-mode="business" role="tab" aria-selected="false">คำนวณสำหรับธุรกิจ SME</button>
  </div>
</div>
<div class="container calc-layout tc" id="tax-personal-panel">
  <form id="tax-form" class="calc-form" autocomplete="off" data-nosubmit>

    <fieldset class="card rv" style="--i:1">
      <legend><span class="step-no">1</span>รายได้ทั้งปี</legend>
      <div class="grid-2">
        <label class="field">
          <span>เงินเดือน (ต่อเดือน)</span>
          <input type="text" inputmode="decimal" data-money id="salary_monthly" placeholder="0">
        </label>
        <label class="field">
          <span>โบนัส / เงินได้อื่นจากนายจ้าง (ทั้งปี)</span>
          <input type="text" inputmode="decimal" data-money id="bonus" placeholder="0">
        </label>
      </div>
      <p class="calc-note">เงินเดือนทั้งปี <strong id="salary_year">0</strong> บาท</p>

      <details class="more" id="more-income">
        <summary>มีรายได้ประเภทอื่น (ฟรีแลนซ์ ขายของ ค่าเช่า ฯลฯ)</summary>
        <div class="grid-2">
          <?php foreach ($incomeFields as $code => [$label, $hint]): ?>
            <?php if (!isset($rules['expenses'][$code === '40(2)' ? '40(1-2)' : $code])) continue; ?>
            <label class="field">
              <span><?= e($label) ?></span>
              <input type="text" inputmode="decimal" data-money data-income="<?= e($code) ?>" placeholder="0">
              <small><?= e($hint) ?></small>
            </label>
          <?php endforeach; ?>
        </div>
      </details>

      <?php if ($sr = $rules['deductions']['senior_exempt'] ?? null): ?>
        <div class="ded-list ded-single">
          <label class="ded-row">
            <span class="ded-info">
              <span class="ded-name"><?= e($sr['label']) ?></span>
              <small>ได้รับยกเว้นเงินได้ <?= number_format($sr['max_amount']) ?> บาท (หักออกก่อนคำนวณค่าใช้จ่าย ใช้ได้สิทธิเดียว)</small>
            </span>
            <span class="ded-input ded-toggle"><input type="checkbox" data-ded="senior_exempt" aria-label="<?= e($sr['label']) ?>"></span>
          </label>
        </div>
      <?php endif; ?>

      <label class="field">
        <span>ภาษีที่ถูกหัก ณ ที่จ่ายไว้แล้วทั้งปี</span>
        <input type="text" inputmode="decimal" data-money id="withheld" placeholder="0">
        <small>ดูได้จากหนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ)</small>
      </label>
    </fieldset>

    <fieldset class="card rv" style="--i:2">
      <legend><span class="step-no">2</span>ค่าลดหย่อน</legend>
      <p class="calc-note">ลดหย่อนส่วนตัว <strong><?= number_format($rules['deductions']['personal']['max_amount'] ?? 0) ?></strong> บาท ระบบใส่ให้อัตโนมัติ</p>

      <?php foreach ($sections as $key => $sec):
          $secRows = array_filter(array_map(fn ($c) => isset($rules['deductions'][$c]) ? [$c, $rules['deductions'][$c]] : null, $sec['codes']));
          if (!$secRows) continue;
          // เพดานรวมของกลุ่มที่รายการในหมวดนี้สังกัด แสดงไว้ท้ายหมวดเลย
          $secCaps = array_unique(array_filter(array_map(fn ($x) => $x[1]['group'], $secRows))); ?>
        <details class="more ded-sec" <?= $key === 'family' ? 'open' : '' ?>>
          <summary><?= e($sec['title']) ?><span class="ded-count"><?= count($secRows) ?> รายการ</span></summary>
          <div class="ded-list">
          <?php foreach ($secRows as [$code, $r]): $hint = implode(' · ', array_filter([deduction_hint($r), $dedNotes[$code] ?? ''])); ?>
            <label class="ded-row">
              <span class="ded-info">
                <span class="ded-name"><?= e($r['label']) ?></span>
                <?php if ($code === 'spouse'): ?><small>ลดหย่อน <?= number_format($r['max_amount']) ?> บาท</small>
                <?php elseif ($hint !== ''): ?><small><?= e($hint) ?></small><?php endif; ?>
              </span>
              <?php if ($code === 'spouse'): ?>
                <span class="ded-input ded-toggle"><input type="checkbox" data-ded="spouse" aria-label="<?= e($r['label']) ?>"></span>
              <?php elseif ($r['per_unit']): ?>
                <span class="ded-input"><input type="number" min="0" max="<?= e((string) ($r['max_units'] ?? 20)) ?>" step="1" data-ded="<?= e($code) ?>" placeholder="0"><span class="ded-unit">คน</span></span>
              <?php else: ?>
                <span class="ded-input"><input type="text" inputmode="decimal" data-money data-ded="<?= e($code) ?>" placeholder="0"><span class="ded-unit">บาท</span></span>
              <?php endif; ?>
            </label>
          <?php endforeach; ?>
          </div>
          <?php foreach ($secCaps as $gc): $g = $rules['groups'][$gc] ?? null; if (!$g) continue;
              $capVal = $g['max_amount'] !== null ? number_format($g['max_amount']) . ' บาท' : rtrim(rtrim(number_format((float) $g['max_pct'], 2), '0'), '.') . '%';
              // ชื่อกลุ่มที่มี "%" อยู่กลางประโยค (เช่น "ไม่เกิน % ของเงินได้...") ให้ใส่ตัวเลขแทนตรงนั้น ?>
            <p class="ded-cap"><?= $g['max_amount'] === null && str_contains($g['label'], '%')
                ? str_replace('%', '<strong>' . e($capVal) . '</strong>', e($g['label']))
                : e($g['label']) . ' <strong>' . e($capVal) . '</strong>' ?></p>
          <?php endforeach; ?>
        </details>
      <?php endforeach; ?>
    </fieldset>

    <div class="form-actions">
      <button type="button" class="btn btn-ghost" id="btn-reset">ล้างข้อมูล</button>
      <label class="check small"><input type="checkbox" id="remember" checked> จำค่าที่กรอกไว้ในเครื่องนี้</label>
    </div>
  </form>

  <div class="tax-dock" id="tax-dock" data-state="zero" aria-hidden="true">
    <div class="dock-text">
      <span class="dock-label" id="dock-label">ภาษีที่ต้องชำระ</span>
      <strong class="dock-amount" id="dock-amount">฿0</strong>
      <span class="dock-sub" id="dock-sub">กรอกรายได้เพื่อเริ่มคำนวณ</span>
    </div>
    <a href="#result-main" class="dock-btn" tabindex="-1">ดูวิธีคิด</a>
  </div>

  <aside class="calc-result" aria-live="polite">
    <div class="card result-main rv" style="--i:1" id="result-main">
      <div class="result-eyebrow">ผลการคำนวณ</div>
      <div class="result-label" id="result-label">ภาษีที่ต้องชำระ</div>
      <div class="result-amount" id="result-amount">0.00</div>
      <div class="result-sub" id="result-sub">กรอกรายได้เพื่อเริ่มคำนวณ</div>
      <div class="rate-meter" aria-hidden="true"><span class="rate-fill" id="rate-fill"></span></div>
      <div class="rate-cap small" id="rate-cap">อัตราภาษีที่แท้จริง 0%</div>
    </div>

    <div class="card rv" style="--i:2">
      <h2 class="card-title">สรุปการคำนวณ</h2>
      <table class="summary">
        <tr><td>เงินได้ทั้งปี</td><td id="r-income">0</td></tr>
        <tr id="r-exempt-row" hidden><td>หักเงินได้ที่ได้รับยกเว้น</td><td id="r-exempt">0</td></tr>
        <tr><td>หักค่าใช้จ่าย</td><td id="r-expense">0</td></tr>
        <tr><td>หักค่าลดหย่อน</td><td id="r-deduction">0</td></tr>
        <tr class="total"><td>เงินได้สุทธิ</td><td id="r-net">0</td></tr>
        <tr><td>ภาษีที่คำนวณได้</td><td id="r-tax">0</td></tr>
        <tr><td>ภาษีหัก ณ ที่จ่าย</td><td id="r-withheld">0</td></tr>
        <tr><td>อัตราภาษีที่แท้จริง / ขั้นสูงสุด</td><td id="r-rates">0% / 0%</td></tr>
      </table>
      <p class="muted small" id="r-method"></p>
      <details class="more">
        <summary>รายละเอียดค่าลดหย่อนที่ใช้ได้</summary>
        <table class="detail" id="r-ded-lines"></table>
      </details>
      <details class="more">
        <summary>ภาษีแต่ละขั้นบันได</summary>
        <table class="detail" id="r-brackets"></table>
      </details>
    </div>

    <div class="card plan rv" style="--i:3">
      <h2 class="card-title">วางแผนลดหย่อนภาษี</h2>
      <div id="plan-list"><p class="muted">กรอกรายได้ก่อน ระบบจะแนะนำให้</p></div>
    </div>

    <div class="card cta rv" style="--i:4">
      <h3>ไม่อยากยื่นภาษีเอง?</h3>
      <p>ให้นักบัญชีช่วยตรวจและยื่นให้</p>
      <a href="<?= e(url('accountants.php?' . http_build_query(array_filter(['service' => $taxServiceId, 'from' => 'tax'])))) ?>" class="btn btn-primary">หานักบัญชีใกล้คุณ</a>
    </div>

    <p class="disclaimer small">
      ผลลัพธ์เป็นการประมาณการเบื้องต้น ไม่ใช่คำปรึกษาทางภาษี (ยังไม่รวมการหักค่าใช้จ่ายตามจริง) กรุณาตรวจสอบกับกรมสรรพากรก่อนยื่นแบบ
      <?php if (!empty($rules['notes'])): ?><br>หมายเหตุปีภาษี <?= e((string) $year) ?>: <?= e($rules['notes']) ?><?php endif; ?>
    </p>
  </aside>
</div>

<div id="tax-business-panel" hidden>
  <?php require APP_ROOT . '/src/views/sme_calculators.php'; ?>
</div>

<script<?= nonce_attr() ?>>window.TAX_RULES = <?= json_for_script($rules) ?>;</script>
<script src="<?= e(asset('js/tax-engine.js')) ?>"></script>
<script src="<?= e(asset('js/tax-ui.js')) ?>"></script>
<script src="<?= e(asset('js/tax-mode.js')) ?>"></script>
<?php endif; ?>

<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
