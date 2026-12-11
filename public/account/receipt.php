<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ใบเสร็จรับเงิน (หรือ ใบกำกับภาษี/ใบเสร็จรับเงิน เมื่อบริษัทจด VAT) ของคำสั่งซื้อที่ชำระแล้ว — หน้าพิมพ์
// ผู้ขายคือเว็บไซต์ (เจ้าของเว็บเป็นคนกลางรับเงิน) จึงออกในนามบริษัทเดียว
$me = Auth::requireLogin();
$o = Shop::orderByNo(input('order'));
if (!$o || !in_array($o['status'], ['paid', 'refunded'], true) || !$o['paid_at']
    || ((int) $o['buyer_id'] !== (int) $me['id'] && !Team::can($me, 'orders_view'))) {
    not_found();
}
$items = Shop::orderItems((int) $o['id']);
$co = $GLOBALS['config']['company'];
$vat = !empty($co['vat_registered']);
$rate = (float) ($co['vat_rate'] ?? 7);
$total = (int) $o['total_satang'];
$vatAmt = $vat ? (int) round($total * $rate / (100 + $rate)) : 0;   // ราคารวม VAT แล้ว → ถอด VAT ออก
$st = Database::pdo()->prepare("SELECT provider, method, provider_ref FROM payments WHERE order_id = ? AND status IN ('successful','refunded') ORDER BY id DESC LIMIT 1");
$st->execute([$o['id']]);
$pay = $st->fetch() ?: null;
$methodTh = ['promptpay' => 'พร้อมเพย์ (QR)', 'card' => 'บัตรเครดิต/เดบิต', 'free' => 'ไม่มีค่าใช้จ่าย'];

$buyerName = $o['invoice_name'] ?: $me['display_name'];
if ((int) $o['buyer_id'] !== (int) $me['id']) {   // แอดมินเปิดดู → ใช้ชื่อผู้ซื้อจริง
    $s = Database::pdo()->prepare('SELECT display_name FROM users WHERE id = ?');
    $s->execute([$o['buyer_id']]);
    $buyerName = $o['invoice_name'] ?: (string) $s->fetchColumn();
}
$title = $vat ? 'ใบกำกับภาษี / ใบเสร็จรับเงิน' : 'ใบเสร็จรับเงิน';
$fmtId = fn(?string $id) => $id && strlen($id) === 13
    ? substr($id, 0, 1) . '-' . substr($id, 1, 4) . '-' . substr($id, 5, 5) . '-' . substr($id, 10, 2) . '-' . substr($id, 12) : (string) $id;
$m = fn(int $s) => number_format($s / 100, 2);
$ready = $co['name'] !== '' && $co['address'] !== '' && (!$vat || $co['tax_id'] !== '');
header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; script-src \'nonce-' . csp_nonce() . '\'');
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<title><?= e($title) ?> <?= e($o['order_no']) ?></title>
<meta name="robots" content="noindex">
<?php require APP_ROOT . '/src/views/print_doc_style.php'; ?>
</head>
<body>
<div class="toolbar"><button type="button" data-print>พิมพ์ / บันทึกเป็น PDF</button></div>
<div class="sheet">
  <?php if (!$ready): ?>
    <div class="warn">ยังไม่ได้ตั้งค่าข้อมูลบริษัท (config/local.php → company: name, address<?= $vat ? ', tax_id' : '' ?>) เอกสารนี้ยังใช้เป็นหลักฐานไม่ได้</div>
  <?php endif; ?>
  <?php if ($o['status'] === 'refunded'): ?><div class="stamp">ยกเลิก — คืนเงินแล้ว</div><?php endif; ?>

  <div class="row">
    <div>
      <strong style="font-size:16px"><?= e($co['name'] ?: $GLOBALS['config']['app_name']) ?></strong><?= $vat ? ' (' . e($co['branch']) . ')' : '' ?><br>
      <?= e($co['address'] ?: '-') ?><br>
      <?php if ($co['tax_id']): ?>เลขประจำตัวผู้เสียภาษีอากร <?= e($fmtId($co['tax_id'])) ?><?php endif; ?>
    </div>
    <div style="text-align:right">
      <h1 style="text-align:right"><?= e($title) ?></h1>
      <?= $vat ? 'ต้นฉบับ' : '' ?><br>
      เลขที่ <strong><?= e($o['order_no']) ?></strong><br>
      วันที่ <?= e(thai_date($o['paid_at'])) ?>
    </div>
  </div>

  <div class="box" style="margin-top:10px">
    <div class="lbl">ลูกค้า</div>
    <div class="row"><div><?= e($buyerName) ?></div>
      <?php if ($o['invoice_tax_id']): ?><div>เลขประจำตัวผู้เสียภาษีอากร <?= e($fmtId($o['invoice_tax_id'])) ?></div><?php endif; ?></div>
    <?php if ($o['invoice_address']): ?><div>ที่อยู่ <?= e($o['invoice_address']) ?></div><?php endif; ?>
  </div>

  <table>
    <thead><tr><th style="width:10mm">ลำดับ</th><th>รายการ</th><th style="width:16mm">จำนวน</th><th style="width:30mm">จำนวนเงิน (บาท)</th></tr></thead>
    <tbody>
      <?php foreach ($items as $i => $it): ?>
        <tr><td class="n"><?= $i + 1 ?></td><td>ไฟล์ดิจิทัล: <?= e($it['title']) ?></td><td class="n">1</td><td class="n"><?= $m((int) $it['price_satang']) ?></td></tr>
      <?php endforeach; ?>
      <?php if ($vat): ?>
        <tr><td colspan="3" style="text-align:right">มูลค่าสินค้า (ไม่รวมภาษีมูลค่าเพิ่ม)</td><td class="n"><?= $m($total - $vatAmt) ?></td></tr>
        <tr><td colspan="3" style="text-align:right">ภาษีมูลค่าเพิ่ม <?= rtrim(rtrim(number_format($rate, 2), '0'), '.') ?>%</td><td class="n"><?= $m($vatAmt) ?></td></tr>
      <?php endif; ?>
      <tr><th colspan="3" style="text-align:right">รวมทั้งสิ้น</th><td class="n"><strong><?= $m($total) ?></strong></td></tr>
      <tr><td colspan="4">(<?= e(Payouts::bahtText($total)) ?>)</td></tr>
    </tbody>
  </table>

  <div class="box" style="margin-top:6px">
    ชำระโดย <?= e($pay ? ($methodTh[$pay['method']] ?? ($pay['method'] ?: $pay['provider'])) : ($total ? '-' : $methodTh['free'])) ?>
    <?php if ($pay && $pay['provider_ref']): ?> · อ้างอิง <?= e($pay['provider_ref']) ?><?php endif; ?>
    · ได้รับเงินแล้วเมื่อ <?= e(thai_date($o['paid_at'])) ?>
  </div>

  <div class="sig"><div>
    <br><br>ลงชื่อ ....................................................... ผู้รับเงิน<br>
    (<?= e($co['signer'] ?: '.......................................................') ?>)
  </div></div>

  <div class="note">เอกสารนี้ออกจากระบบอิเล็กทรอนิกส์ · คำสั่งซื้อ <?= e($o['order_no']) ?>
    <?php if (!$vat): ?> · ผู้ขายยังไม่ได้จดทะเบียนภาษีมูลค่าเพิ่ม ราคานี้ไม่มีภาษีมูลค่าเพิ่ม<?php endif; ?></div>
</div>
</body>
</html>
