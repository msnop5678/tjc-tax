<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$uid = (int) $me['id'];
$acct = Shop::sellerAccount($uid);
$bal = Payouts::balances($uid);
$list = Payouts::sellerPayouts($uid);
$cfg = $GLOBALS['config']['payout'];
$banks = Shop::banks();
$m = fn(int $satang) => number_format($satang / 100, 2);

$pageTitle = 'การโอนรายได้';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container"><h1>การโอนรายได้</h1>
  <p><a class="pill-link is-back" href="<?= e(url('account/sales.php')) ?>">รายการขาย</a></p></div></section>
<div class="container">
  <?php if (!$acct): ?>
    <div class="alert alert-error alert-act"><span>ยังไม่มีบัญชีรับเงิน ต้องกรอกก่อนจึงจะโอนรายได้ได้</span><a class="btn btn-sm btn-outline" href="<?= e(url('account/seller.php?next=' . rawurlencode('account/payouts.php'))) ?>">กรอกข้อมูลผู้ขาย</a></div>
  <?php elseif (!$acct['verified'] || trim((string) $acct['address']) === ''): ?>
    <div class="alert alert-warn">
      <?= !$acct['verified'] ? 'บัญชีรับเงินของคุณรอแอดมินตรวจสอบ ' : '' ?>
      <?= trim((string) $acct['address']) === '' ? 'กรุณา<a href="' . e(url('account/seller.php')) . '">เพิ่มที่อยู่</a>สำหรับออกหนังสือรับรองการหักภาษี ณ ที่จ่าย ' : '' ?>
      — ยอดจะรวมเข้ารอบโอนเมื่อข้อมูลครบและได้รับการยืนยัน</div>
  <?php endif; ?>

  <div class="stat-row">
    <div class="card stat"><div class="muted small">อยู่ในระยะคุ้มครอง <?= Payouts::holdDays() ?> วัน</div><div class="big-num"><?= $m($bal['hold']) ?></div>
      <?php if ($bal['next_release']): ?><div class="small">ยอดแรกพร้อมโอน <?= e(thai_date($bal['next_release'])) ?></div><?php endif; ?>
      <?php if ($bal['held']): ?><div class="small error">พักไว้ ฿<?= $m($bal['held']) ?> เพราะไฟล์สินค้าหาย กรุณาอัปโหลดไฟล์ใหม่แล้วส่งตรวจ</div><?php endif; ?>
      <?php if ($bal['repeat']): ?><div class="small">พักไว้ ฿<?= $m($bal['repeat']) ?> เพราะลูกค้าจ่ายซื้อไฟล์เดิมซ้ำ รอทีมงานคืนเงิน</div><?php endif; ?></div>
    <div class="card stat"><div class="muted small">พร้อมเข้ารอบโอนถัดไป</div><div class="big-num"><?= $m($bal['available']) ?></div>
      <?php if ($bal['available'] > 0 && $bal['available'] < $cfg['min_payout_baht'] * 100): ?><div class="small">ขั้นต่ำ ฿<?= number_format((float) $cfg['min_payout_baht']) ?> — ยกไปรอบหน้า</div><?php endif; ?></div>
    <div class="card stat"><div class="muted small">กำลังโอน</div><div class="big-num"><?= $m($bal['processing']) ?></div></div>
    <div class="card stat"><div class="muted small">โอนแล้ว (สุทธิ)</div><div class="big-num"><?= $m($bal['paid']) ?></div>
      <?php if ($bal['wht_paid']): ?><div class="small">ภาษีหัก ณ ที่จ่ายสะสม ฿<?= $m($bal['wht_paid']) ?></div><?php endif; ?></div>
  </div>
  <p class="muted small">
    ยอดที่แสดงคือรายได้หลังหักค่าธรรมเนียมแพลตฟอร์มแล้ว ·
    <?php if ((float) $cfg['wht_rate'] > 0): ?>
      หักภาษี ณ ที่จ่าย <?= e(rtrim(rtrim(number_format((float) $cfg['wht_rate'], 2), '0'), '.')) ?>%
      <?= (float) $cfg['wht_min_baht'] > 0 ? 'เมื่อยอดโอนครั้งนั้นตั้งแต่ ฿' . number_format((float) $cfg['wht_min_baht']) : '' ?>
      และออกหนังสือรับรอง (50 ทวิ) ให้ใช้ยื่นภาษีประจำปี
    <?php endif; ?></p>

  <h2>ประวัติการโอน</h2>
  <?php if (!$list): ?>
    <div class="card empty"><p class="muted">ยังไม่มีการโอน</p></div>
  <?php else: ?>
    <div class="card table-wrap adm-cards"><table class="data pay-table">
      <thead><tr><th>อ้างอิง</th><th>ยอดขายช่วง</th><th class="num">รายการ</th><th class="num">รายได้</th><th class="num">ภาษีหัก</th><th class="num">โอนสุทธิ</th><th>สถานะ</th><th></th></tr></thead>
      <tbody><?php foreach ($list as $p): ?>
        <tr><td class="mono nowrap"><?= e(Payouts::ref($p)) ?></td>
          <td class="small"><?= e(thai_date($p['period_start'])) ?> – <?= e(thai_date($p['period_end'])) ?></td>
          <td class="num"><?= (int) $p['item_count'] ?></td>
          <td class="num"><?= $m((int) $p['gross_satang']) ?></td><td class="num"><?= $m((int) $p['wht_satang']) ?></td>
          <td class="num"><strong><?= $m((int) $p['net_satang']) ?></strong></td>
          <td><span class="badge status-<?= e($p['status']) ?>"><?= e(Payouts::STATUS_LABELS[$p['status']]) ?></span>
            <div class="muted small">
              <?php if ($p['status'] === 'paid'): ?><?= e(thai_date($p['paid_at'])) ?> · <?= Shop::bankBadge((string) $p['bank_code']) ?> xxx<?= e(substr((string) $p['bank_account'], -4)) ?>
              <?php elseif ($p['status'] === 'failed'): ?><?= e((string) $p['failure_reason']) ?> (ยอดกลับเข้ารอบถัดไป)<?php endif; ?></div></td>
          <td class="nowrap"><?php if ($p['wht_doc_no']): ?><a class="pill-link is-out" href="<?= e(url('account/wht-cert.php?id=' . (int) $p['id'])) ?>" target="_blank" rel="noopener">50 ทวิ</a><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
