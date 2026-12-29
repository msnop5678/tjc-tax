<?php
/** @var string $toName @var array $order @var array $items */
$subject = 'ชำระเงินสำเร็จ คำสั่งซื้อ ' . $order['order_no'];
$missing = array_filter($items, fn($it) => !empty($it['missing']));
$preheader = $missing ? 'ได้รับเงินแล้ว แต่บางไฟล์ยังดาวน์โหลดไม่ได้ชั่วคราว' : 'ดาวน์โหลดไฟล์ได้ทันทีที่หน้าไฟล์ของฉัน';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<?php if ($missing): ?>
<p>ขอบคุณสำหรับการสั่งซื้อ เราได้รับเงินแล้ว แต่ไฟล์ต่อไปนี้<strong>ยังดาวน์โหลดไม่ได้ชั่วคราว</strong>: <?= e(implode(', ', array_column($missing, 'title'))) ?></p>
<p>ทีมงานได้รับแจ้งแล้ว หากต้องการสอบถามหรือขอเงินคืน <a href="<?= e(abs_url('contact.php')) ?>">ติดต่อทีมงาน</a>พร้อมแจ้งเลขที่คำสั่งซื้อ</p>
<?php else: ?>
<p>ขอบคุณสำหรับการสั่งซื้อ ไฟล์พร้อมให้ดาวน์โหลดแล้ว</p>
<?php endif; ?>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;border-collapse:collapse;">
  <?php foreach ($items as $it): ?>
    <tr><td style="padding:8px 0;border-bottom:1px solid #e3e7ec;"><?= e($it['title']) ?></td>
        <td style="padding:8px 0;border-bottom:1px solid #e3e7ec;text-align:right;white-space:nowrap;"><?= e(Shop::baht($it['price_satang'])) ?></td></tr>
  <?php endforeach; ?>
  <tr><td style="padding:10px 0;font-weight:bold;">รวม</td><td style="padding:10px 0;text-align:right;font-weight:bold;"><?= e((int) $order['total_satang'] ? Shop::baht($order['total_satang']) : 'ฟรี') ?></td></tr>
</table>
<p style="font-size:13px;color:#6b7686;">เลขที่คำสั่งซื้อ <?= e($order['order_no']) ?> · <?= e(thai_date($order['paid_at'] ?? date('Y-m-d H:i:s'))) ?>
  <?php if ($order['invoice_tax_id']): ?><br>ใบกำกับภาษีในนาม <?= e($order['invoice_name']) ?> (<?= e($order['invoice_tax_id']) ?>)<?php endif; ?>
  <br><a href="<?= e(abs_url('account/receipt.php?order=' . rawurlencode($order['order_no']))) ?>">ดู / พิมพ์<?= !empty($GLOBALS['config']['company']['vat_registered']) ? 'ใบกำกับภาษี' : 'ใบเสร็จรับเงิน' ?></a></p>
<?php $btnUrl = abs_url('account/purchases.php'); $btnText = $missing ? 'ดูไฟล์ของฉัน' : 'ดาวน์โหลดไฟล์'; require __DIR__ . '/_button.php'; ?>
<p style="font-size:13px;color:#6b7686;">ไฟล์แต่ละรายการดาวน์โหลดได้ <?= (int) $GLOBALS['config']['shop']['max_downloads'] ?> ครั้ง และใช้ได้ตามสิทธิ์การใช้งานที่ระบุในหน้าสินค้า</p>
