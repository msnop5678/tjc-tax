<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireAdmin('payouts');
$cfg = $GLOBALS['config']['payout'];
$banks = Shop::banks();
$m = fn(int $s) => number_format($s / 100, 2);
$batchId = (int) input('batch');
$month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', input('month')) ? input('month') : date('Y-m', strtotime('first day of last month'));

if (is_post()) {
    verify_csrf();
    $back = url('admin/payouts.php') . ($batchId ? '?batch=' . $batchId : '');
    try {
        switch (input('action')) {
            case 'create_batch':
                $id = Payouts::createBatch((int) $me['id'], str_limit(input('note'), 500));
                if ($id) {
                    flash('success', 'สร้างรอบโอนแล้ว ดาวน์โหลดไฟล์โอนเงินไปทำรายการที่ธนาคาร แล้วกลับมาบันทึกผลทีละรายการ');
                    redirect(url('admin/payouts.php') . '?batch=' . $id);
                }
                flash('error', 'ไม่มีผู้ขายที่พร้อมโอนในรอบนี้');
                break;
            case 'mark_paid':
                $ok = Payouts::markPaid((int) input('id'), str_limit(input('ref'), 100), input('date') ?: date('Y-m-d'));
                flash($ok ? 'success' : 'error', $ok ? 'บันทึกโอนแล้ว และแจ้งผู้ขายทางอีเมล' : 'รายการนี้ไม่ได้อยู่ในสถานะรอโอน');
                break;
            case 'mark_failed':
                $reason = str_limit(input('reason'), 500);
                if ($reason === '') { flash('error', 'กรุณาระบุสาเหตุที่โอนไม่สำเร็จ (ผู้ขายจะเห็น)'); break; }
                $ok = Payouts::markFailed((int) input('id'), $reason);
                flash($ok ? 'success' : 'error', $ok ? 'บันทึกโอนไม่สำเร็จ ยอดกลับเข้ากองรอโอนรอบหน้า' : 'รายการนี้ไม่ได้อยู่ในสถานะรอโอน');
                break;
        }
    } catch (InvalidArgumentException $ex) {
        flash('error', $ex->getMessage());
    }
    redirect($back);
}

// ---------------- ดาวน์โหลดไฟล์ ----------------
$export = input('export');
if ($export === 'bank' && $batchId && Payouts::batch($batchId)) {
    AdminLog::record((int) $me['id'], AdminLog::page(), 'export_bank', (string) $batchId);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payout-batch-' . $batchId . '.csv"');
    echo Payouts::bankCsv($batchId);
    exit;
}
if (in_array($export, ['pnd3', 'pnd53'], true)) {
    $rep = Payouts::whtReport($month);
    AdminLog::record((int) $me['id'], AdminLog::page(), 'export_' . $export, $month);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $export . '-' . $month . '.csv"');
    echo Payouts::whtCsv($rep[$export], $export === 'pnd3' ? 'ภ.ง.ด.3' : 'ภ.ง.ด.53');
    exit;
}

$view = $batchId ? 'batch' : (input('view') === 'wht' ? 'wht' : 'overview');
$batch = $view === 'batch' ? Payouts::batch($batchId) : null;
if ($view === 'batch' && !$batch) not_found();

$pageTitle = 'โอนรายได้ผู้ขาย';
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container">
  <div class="adm-head is-title"><?= $admTitleIcon() ?><div><h2>โอนรายได้ผู้ขาย</h2>
    <p>สร้างรอบโอน ดาวน์โหลดไฟล์โอนเงินให้ธนาคาร บันทึกผล และออกรายงานภาษีหัก ณ ที่จ่าย</p></div></div>
  <nav class="adm-subtabs" data-swap>
    <a href="<?= e(url('admin/payouts.php')) ?>" class="<?= $view === 'overview' ? 'active' : '' ?>">รอบโอน</a>
    <?php if ($view === 'batch'): ?><a class="active">รอบ #<?= (int) $batchId ?></a><?php endif; ?>
    <a href="<?= e(url('admin/payouts.php?view=wht')) ?>" class="<?= $view === 'wht' ? 'active' : '' ?>">รายงานภาษีหัก ณ ที่จ่าย</a>
  </nav>

  <?php if (!Payouts::companyConfigured()): ?>
    <div class="alert alert-error">ยังไม่ได้ตั้งค่าข้อมูลบริษัทผู้หักภาษี (ชื่อ เลขผู้เสียภาษี ที่อยู่) ใน config/local.php → <code>company</code> หนังสือรับรอง 50 ทวิ จะยังใช้จริงไม่ได้</div>
  <?php endif; ?>

<?php if ($view === 'overview'):
    $groups = Payouts::eligible();
    $ready = array_filter($groups, fn($g) => !$g['issues']);
    $held = count(array_filter(Shop::undelivered(), fn($r) => !$r['in_payout'] && (int) $r['seller_net_satang'] > 0));
    $repeat = count(array_filter(Shop::repeatPurchases(), fn($r) => !$r['in_payout'] && (int) $r['seller_net_satang'] > 0));
    $sum = fn(array $gs, string $k) => array_sum(array_column($gs, $k)); ?>
  <div class="adm-info">
    <p class="small">เงื่อนไข: ยอดขายที่ชำระก่อน <strong><?= e(thai_date(Payouts::cutoff())) ?></strong> (พ้นระยะคุ้มครอง <?= Payouts::holdDays() ?> วัน) ·
      ขั้นต่ำต่อการโอน ฿<?= number_format((float) $cfg['min_payout_baht']) ?> ·
      หักภาษี ณ ที่จ่าย <?= e((string) $cfg['wht_rate']) ?>% เมื่อยอดตั้งแต่ ฿<?= number_format((float) $cfg['wht_min_baht']) ?>
      <span class="muted">(ตั้งค่าใน config → payout)</span></p>
    <?php if ($held): ?><p class="small error">พักไว้ <?= $held ?> รายการ เพราะไฟล์สินค้าหายและลูกค้ายังไม่ได้ดาวน์โหลด (ดูที่หน้าคำสั่งซื้อ)</p><?php endif; ?>
    <?php if ($repeat): ?><p class="small error">พักไว้ <?= $repeat ?> รายการ เพราะลูกค้าซื้อไฟล์เดิมซ้ำ รอคืนเงิน (ดูที่หน้าคำสั่งซื้อ)</p><?php endif; ?>
  </div>

  <div class="adm-head"><div><h2>ยอดรอโอนรอบถัดไป</h2></div></div>
  <?php if (!$groups): ?>
    <div class="adm-empty"><p>ยังไม่มียอดที่พ้นระยะคุ้มครอง</p></div>
  <?php else: ?>
    <div class="adm-table adm-cards table-wrap"><table class="data">
      <thead><tr><th>ผู้ขาย</th><th>บัญชี</th><th class="num">รายการ</th><th class="num">รายได้</th><th class="num">ภาษีหัก</th><th class="num">โอนสุทธิ</th><th>สถานะ</th></tr></thead>
      <tbody><?php foreach ($groups as $g): $a = $g['account']; ?>
        <tr><td><?= e($g['seller_name']) ?><div class="muted small"><?= e($g['email']) ?></div></td>
          <td class="small"><?php if ($a): ?><?= e($a['legal_name']) ?> <span class="muted">(<?= $a['entity_type'] === 'company' ? 'นิติบุคคล' : 'บุคคล' ?>)</span><br><?= Shop::bankBadge((string) $a['bank_code'], false) ?> <span class="mono"><?= e($a['bank_account']) ?></span><?php else: ?>-<?php endif; ?></td>
          <td class="num"><?= (int) $g['item_count'] ?></td><td class="num"><?= $m($g['gross']) ?></td><td class="num"><?= $m($g['wht']) ?></td><td class="num"><strong><?= $m($g['net']) ?></strong></td>
          <td><?php if (!$g['issues']): ?><span class="badge status-paid">พร้อมโอน</span>
            <?php else: ?><ul class="issue-list small"><?php foreach ($g['issues'] as $i): ?><li><?= e(Payouts::ISSUE_LABELS[$i]) ?></li><?php endforeach; ?></ul><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody>
      <tfoot><tr><th colspan="3">พร้อมโอน <?= count($ready) ?> ราย</th><th class="num" data-label="รายได้"><?= $m($sum($ready, 'gross')) ?></th><th class="num" data-label="ภาษีหัก"><?= $m($sum($ready, 'wht')) ?></th><th class="num" data-label="โอนสุทธิ"><?= $m($sum($ready, 'net')) ?></th><th></th></tr></tfoot>
    </table></div>
    <?php if ($ready): ?>
      <form method="post" class="adm-info adm-batch-form"><?= csrf_field() ?>
        <label class="field"><span>หมายเหตุรอบนี้ (ไม่บังคับ)</span><input type="text" name="note" maxlength="500"></label>
        <button class="btn btn-primary" name="action" value="create_batch" data-confirm="สร้างรอบโอนสำหรับผู้ขาย <?= count($ready) ?> ราย ยอดรวม ฿<?= $m($sum($ready, 'net')) ?> ?">สร้างรอบโอน (<?= count($ready) ?> ราย)</button>
        <span class="muted small">ผู้ขายที่ยังมีปัญหาจะยกไปรอบหน้า ยืนยันบัญชีผู้ขายได้ที่<a href="<?= e(url('admin/?tab=sellers')) ?>">แท็บผู้ขาย</a></span>
      </form>
    <?php endif; ?>
  <?php endif; ?>

  <div class="adm-head"><div><h2>รอบโอนที่ผ่านมา</h2></div></div>
  <?php $batches = Payouts::batches(); if (!$batches): ?>
    <div class="adm-empty"><p>ยังไม่มีรอบโอน</p></div>
  <?php else: ?>
    <div class="adm-table adm-cards table-wrap"><table class="data">
      <thead><tr><th>รอบ</th><th>สร้างเมื่อ</th><th class="num">ผู้ขาย</th><th class="num">โอนสุทธิ</th><th class="num">ภาษีหัก</th><th>สถานะ</th></tr></thead>
      <tbody><?php foreach ($batches as $b): ?>
        <tr><td><a class="pill-link" data-swap href="?batch=<?= (int) $b['id'] ?>">รอบ #<?= (int) $b['id'] ?></a><?php if ($b['note']): ?><div class="muted small"><?= e($b['note']) ?></div><?php endif; ?></td>
          <td class="small"><?= e(thai_date($b['created_at'])) ?> <?= e(date('H:i', strtotime($b['created_at']))) ?><div class="muted"><?= e((string) $b['created_by_name']) ?></div></td>
          <td class="num"><?= (int) $b['payout_count'] ?></td><td class="num"><?= $m((int) $b['net_total']) ?></td><td class="num"><?= $m((int) $b['wht_total']) ?></td>
          <td><span class="badge status-<?= e($b['status']) ?>"><?= $b['status'] === 'completed' ? 'เสร็จสิ้น' : 'รอโอน ' . (int) $b['pending_count'] . ' ราย' ?></span>
            <?php if ((int) $b['failed_count']): ?><div class="small error">ไม่สำเร็จ <?= (int) $b['failed_count'] ?></div><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>

<?php elseif ($view === 'batch'): $rows = Payouts::batchPayouts($batchId); $pending = array_filter($rows, fn($r) => $r['status'] === 'pending'); ?>
  <div class="adm-info">
    <p>รอบ #<?= (int) $batchId ?> · สร้างเมื่อ <?= e(thai_date($batch['created_at'])) ?> · รวมยอดขายที่ชำระก่อน <?= e(thai_date($batch['cutoff_at'])) ?>
      <?= $batch['note'] ? '· ' . e($batch['note']) : '' ?></p>
    <?php if ($pending): ?>
      <p><a class="btn btn-primary" href="?batch=<?= (int) $batchId ?>&export=bank">ดาวน์โหลดไฟล์โอนเงิน (CSV) — <?= count($pending) ?> รายการ ฿<?= $m(array_sum(array_column($pending, 'net_satang'))) ?></a></p>
      <p class="muted small">ใช้ไฟล์นี้ทำรายการโอนหลายบัญชี (Bulk payment) ใน Internet Banking ของบริษัท ใส่ "อ้างอิง" ตามคอลัมน์ในไฟล์ เมื่อโอนเสร็จแล้วกลับมากด "โอนแล้ว" ทีละรายการด้านล่าง</p>
    <?php else: ?>
      <p class="muted">บันทึกผลครบทุกรายการแล้ว</p>
    <?php endif; ?>
  </div>
  <div class="adm-table adm-cards table-wrap"><table class="data batch-table">
    <thead><tr><th>อ้างอิง</th><th>ผู้รับเงิน</th><th>บัญชี</th><th class="num">รายได้</th><th class="num">ภาษีหัก</th><th class="num">โอนสุทธิ</th><th>สถานะ / บันทึกผล</th></tr></thead>
    <tbody><?php foreach ($rows as $p): ?>
      <tr><td class="mono"><?= e(Payouts::ref($p)) ?><div class="muted small"><?= (int) $p['item_count'] ?> รายการ</div></td>
        <td><?= e((string) $p['legal_name']) ?><div class="muted small"><?= e($p['display_name']) ?> · <?= e(Shop::validTaxId((string) $p['tax_id']) ? $p['tax_id'] : '-') ?></div></td>
        <td class="small"><?= Shop::bankBadge((string) $p['bank_code']) ?><div class="mono adm-acct"><?= e((string) $p['bank_account']) ?></div></td>
        <td class="num"><?= $m((int) $p['gross_satang']) ?></td><td class="num"><?= $m((int) $p['wht_satang']) ?></td><td class="num"><strong><?= $m((int) $p['net_satang']) ?></strong></td>
        <td>
          <?php if ($p['status'] === 'pending'): ?>
            <form method="post" class="payout-actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
              <input type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" aria-label="วันที่โอน">
              <input type="text" name="ref" placeholder="เลขอ้างอิงธนาคาร" aria-label="เลขอ้างอิงธนาคาร" maxlength="100">
              <button class="btn btn-primary" name="action" value="mark_paid">โอนแล้ว</button></form>
            <form method="post" class="payout-actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
              <input type="text" name="reason" placeholder="สาเหตุ เช่น เลขบัญชีผิด" aria-label="สาเหตุที่โอนไม่สำเร็จ" maxlength="500">
              <button class="btn btn-ghost" name="action" value="mark_failed">โอนไม่สำเร็จ</button></form>
          <?php else: ?>
            <span class="badge status-<?= e($p['status']) ?>"><?= e(Payouts::STATUS_LABELS[$p['status']]) ?></span>
            <div class="small"><?php if ($p['status'] === 'paid'): ?><?= e(thai_date($p['paid_at'])) ?> <?= e((string) $p['transfer_ref']) ?>
              <?php if ($p['wht_doc_no']): ?><br><a class="pill-link is-out" href="<?= e(url('account/wht-cert.php?id=' . (int) $p['id'])) ?>" target="_blank">50 ทวิ <?= e($p['wht_doc_no']) ?></a><?php endif; ?>
              <?php else: ?><span class="error"><?= e((string) $p['failure_reason']) ?></span><?php endif; ?></div>
          <?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>

<?php else: $rep = Payouts::whtReport($month); [$y, $mo] = array_map('intval', explode('-', $month)); ?>
  <form class="adm-info" method="get" data-swap><input type="hidden" name="view" value="wht">
    <label class="field"><span>เดือนที่จ่ายเงิน</span><input type="month" name="month" value="<?= e($month) ?>" data-autosubmit></label>
    <p class="muted small">ยื่นแบบและนำส่งภาษีภายในวันที่ 7 ของเดือนถัดไป (ยื่นทางอินเทอร์เน็ตได้ถึงวันที่ 15) — ภ.ง.ด.3 สำหรับผู้ขายบุคคลธรรมดา, ภ.ง.ด.53 สำหรับนิติบุคคล</p>
  </form>
  <?php foreach (['pnd3' => 'ภ.ง.ด.3 (บุคคลธรรมดา)', 'pnd53' => 'ภ.ง.ด.53 (นิติบุคคล)'] as $k => $label): $rs = $rep[$k]; ?>
    <div class="adm-head"><div><h2><?= e($label) ?> — <?= e(substr(thai_date(sprintf('%04d-%02d-01', $y, $mo)), 2)) ?></h2></div></div>
    <?php if (!$rs): ?>
      <div class="adm-empty"><p>ไม่มีรายการ</p></div>
    <?php else: ?>
      <div class="adm-table adm-cards table-wrap"><table class="data">
        <thead><tr><th>#</th><th>เลขผู้เสียภาษี</th><th>ชื่อ</th><th>วันที่จ่าย</th><th class="num">อัตรา</th><th class="num">เงินที่จ่าย</th><th class="num">ภาษีที่หัก</th><th>50 ทวิ</th></tr></thead>
        <tbody><?php foreach ($rs as $i => $r): ?>
          <tr><td><?= $i + 1 ?></td><td class="mono"><?= e((string) $r['tax_id']) ?></td><td><?= e((string) $r['legal_name']) ?></td><td><?= e(thai_date($r['paid_at'])) ?></td>
            <td class="num"><?= e(rtrim(rtrim((string) $r['wht_rate'], '0'), '.')) ?>%</td><td class="num"><?= $m((int) $r['gross_satang']) ?></td><td class="num"><?= $m((int) $r['wht_satang']) ?></td>
            <td><a class="pill-link is-out" href="<?= e(url('account/wht-cert.php?id=' . (int) $r['id'])) ?>" target="_blank"><?= e($r['wht_doc_no']) ?></a></td></tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr><th colspan="5">รวม <?= count($rs) ?> ราย</th><th class="num" data-label="เงินที่จ่าย"><?= $m(array_sum(array_column($rs, 'gross_satang'))) ?></th><th class="num" data-label="ภาษีที่หัก"><?= $m(array_sum(array_column($rs, 'wht_satang'))) ?></th><th></th></tr></tfoot>
      </table></div>
      <p><a class="btn btn-ghost" href="?view=wht&month=<?= e($month) ?>&export=<?= $k ?>">ดาวน์โหลด CSV</a></p>
    <?php endif; ?>
  <?php endforeach; ?>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
