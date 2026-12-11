<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// หนังสือรับรองการหักภาษี ณ ที่จ่าย ตามมาตรา 50 ทวิ แห่งประมวลรัษฎากร (หน้าพิมพ์)
$me = Auth::requireLogin();
$p = Payouts::find((int) input('id'));
if (!$p || $p['status'] !== 'paid' || !$p['wht_doc_no']
    || ((int) $p['seller_id'] !== (int) $me['id'] && !Team::can($me, 'payouts'))) {
    not_found();
}
$co = $GLOBALS['config']['company'];
$cfg = $GLOBALS['config']['payout'];
$row = (int) $cfg['wht_income_row'];
$isCompany = $p['entity_type'] === 'company';
$fmtId = fn(?string $id) => $id && strlen($id) === 13
    ? substr($id, 0, 1) . ' ' . substr($id, 1, 4) . ' ' . substr($id, 5, 5) . ' ' . substr($id, 10, 2) . ' ' . substr($id, 12) : (string) $id;
$m = fn(int $s) => number_format($s / 100, 2);
$box = fn(bool $on) => $on ? '☑' : '☐';
$incomeRows = [
    1 => 'เงินเดือน ค่าจ้าง เบี้ยเลี้ยง โบนัส ฯลฯ ตามมาตรา 40 (1)',
    2 => 'ค่าธรรมเนียม ค่านายหน้า ฯลฯ ตามมาตรา 40 (2)',
    3 => 'ค่าแห่งลิขสิทธิ์ ฯลฯ ตามมาตรา 40 (3)',
    4 => 'ดอกเบี้ย เงินปันผล ฯลฯ ตามมาตรา 40 (4)',
    5 => 'การจ่ายเงินได้ที่ต้องหักภาษี ณ ที่จ่าย ตามคำสั่งกรมสรรพากรที่ออกตามมาตรา 3 เตรส เช่น รางวัล ส่วนลดหรือประโยชน์ใดๆ เนื่องจากการส่งเสริมการขาย ค่าจ้างทำของ ค่าโฆษณา ค่าเช่า ค่าขนส่ง ค่าบริการ ฯลฯ',
    6 => 'อื่นๆ (ระบุ)',
];
header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; script-src \'nonce-' . csp_nonce() . '\'');
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<title>50 ทวิ เลขที่ <?= e($p['wht_doc_no']) ?></title>
<meta name="robots" content="noindex">
<?php require APP_ROOT . '/src/views/print_doc_style.php'; ?>
</head>
<body>
<div class="toolbar"><button type="button" data-print>พิมพ์ / บันทึกเป็น PDF</button></div>
<div class="sheet">
  <?php if (!Payouts::companyConfigured()): ?>
    <div class="warn">ยังไม่ได้ตั้งค่าข้อมูลบริษัทผู้หักภาษี (config/local.php → company) เอกสารนี้ยังใช้จริงไม่ได้</div>
  <?php endif; ?>
  <div class="row"><div>ฉบับที่ 1 (สำหรับผู้ถูกหักภาษี ณ ที่จ่าย ใช้แนบพร้อมกับแบบแสดงรายการภาษี)</div><div>เลขที่ <strong><?= e($p['wht_doc_no']) ?></strong></div></div>
  <h1>หนังสือรับรองการหักภาษี ณ ที่จ่าย</h1>
  <div class="sub">ตามมาตรา 50 ทวิ แห่งประมวลรัษฎากร</div>

  <div class="box">
    <div class="lbl">ผู้มีหน้าที่หักภาษี ณ ที่จ่าย</div>
    <div class="row"><div>ชื่อ <?= e($co['name'] ?: '-') ?> (<?= e($co['branch']) ?>)</div><div>เลขประจำตัวผู้เสียภาษีอากร <?= e($fmtId($co['tax_id']) ?: '-') ?></div></div>
    <div>ที่อยู่ <?= e($co['address'] ?: '-') ?></div>
  </div>
  <div class="box">
    <div class="lbl">ผู้ถูกหักภาษี ณ ที่จ่าย</div>
    <div class="row"><div>ชื่อ <?= e((string) $p['legal_name']) ?></div><div>เลขประจำตัวผู้เสียภาษีอากร <?= e($fmtId($p['tax_id'])) ?></div></div>
    <div>ที่อยู่ <?= e((string) $p['address']) ?></div>
  </div>
  <div class="box">
    ลำดับที่ในแบบ &nbsp;
    <?= $box(!$isCompany) ?> (4) ภ.ง.ด.3 &nbsp; <?= $box($isCompany) ?> (7) ภ.ง.ด.53 &nbsp;
    <?= $box(false) ?> ภ.ง.ด.1ก &nbsp; <?= $box(false) ?> ภ.ง.ด.2
  </div>

  <table>
    <thead><tr><th>ประเภทเงินได้พึงประเมินที่จ่าย</th><th style="width:22mm">วัน เดือน ปี ที่จ่าย</th><th style="width:28mm">จำนวนเงินที่จ่าย</th><th style="width:26mm">ภาษีที่หักและนำส่งไว้</th></tr></thead>
    <tbody>
      <?php foreach ($incomeRows as $i => $label): $on = $i === $row; ?>
        <tr><td><?= $i ?>. <?= e($label) ?><?= $on && $cfg['wht_income_desc'] ? ' — <strong>' . e($cfg['wht_income_desc']) . '</strong>' : '' ?></td>
          <td><?= $on ? e(thai_date($p['paid_at'])) : '' ?></td>
          <td class="n"><?= $on ? $m((int) $p['gross_satang']) : '' ?></td>
          <td class="n"><?= $on ? $m((int) $p['wht_satang']) : '' ?></td></tr>
      <?php endforeach; ?>
      <tr><th colspan="2" style="text-align:right">รวมเงินที่จ่ายและภาษีที่หักนำส่ง</th><td class="n"><strong><?= $m((int) $p['gross_satang']) ?></strong></td><td class="n"><strong><?= $m((int) $p['wht_satang']) ?></strong></td></tr>
      <tr><td colspan="4">รวมเงินภาษีที่หักนำส่ง (ตัวอักษร) <strong><?= e(Payouts::bahtText((int) $p['wht_satang'])) ?></strong></td></tr>
    </tbody>
  </table>

  <div class="box" style="margin-top:6px">ผู้จ่ายเงิน &nbsp; <?= $box(true) ?> (1) หัก ณ ที่จ่าย &nbsp; <?= $box(false) ?> (2) ออกให้ตลอดไป &nbsp; <?= $box(false) ?> (3) ออกให้ครั้งเดียว &nbsp; <?= $box(false) ?> (4) อื่นๆ</div>

  <div class="sig"><div>
    ขอรับรองว่าข้อความและตัวเลขดังกล่าวข้างต้นถูกต้องตรงกับความจริงทุกประการ<br><br><br>
    ลงชื่อ ....................................................... ผู้จ่ายเงิน<br>
    (<?= e($co['signer'] ?: '.......................................................') ?>)<br>
    <?= e(thai_date($p['paid_at'])) ?><br>
    (วัน เดือน ปี ที่ออกหนังสือรับรอง)
  </div></div>

  <div class="note">อ้างอิงการโอน <?= e(Payouts::ref($p)) ?><?= $p['transfer_ref'] ? ' / ' . e($p['transfer_ref']) : '' ?> ·
    รายได้จากการขายไฟล์ <?= (int) $p['item_count'] ?> รายการ ช่วง <?= e(thai_date($p['period_start'])) ?> – <?= e(thai_date($p['period_end'])) ?>
    · ยอดโอนสุทธิ <?= $m((int) $p['net_satang']) ?> บาท</div>
</div>
</body>
</html>
