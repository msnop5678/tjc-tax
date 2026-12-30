<?php
/** @var string $toName @var array $order @var array $items @var int $netSatang */
$subject = count($items) === 1 ? 'ขายได้แล้ว: ' . $items[0]['title'] : 'ขายได้แล้ว ' . count($items) . ' รายการ';
$preheader = 'รายได้สุทธิ ฿' . number_format($netSatang / 100, 2);
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>ยินดีด้วย มีผู้ซื้อไฟล์ของคุณ</p>
<?php if ($missing = array_filter($items, fn($it) => !empty($it['missing']))): ?>
<p style="color:#b4432f;"><strong>ไฟล์ของ <?= e(implode(', ', array_column($missing, 'title'))) ?> หายจากระบบ</strong> ผู้ซื้อยังดาวน์โหลดไม่ได้ กรุณาอัปโหลดไฟล์ใหม่แล้วส่งตรวจ รายได้ของรายการนี้จะพักไว้จนกว่าไฟล์ใหม่จะผ่านการตรวจ</p>
<?php endif; ?>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;border-collapse:collapse;">
  <?php foreach ($items as $it): ?>
    <tr><td style="padding:8px 0;border-bottom:1px solid #e3e7ec;"><?= e($it['title']) ?></td>
        <td style="padding:8px 0;border-bottom:1px solid #e3e7ec;text-align:right;white-space:nowrap;"><?= e(Shop::baht($it['price_satang'])) ?></td></tr>
  <?php endforeach; ?>
  <tr><td style="padding:10px 0;">รายได้สุทธิหลังหักค่าธรรมเนียม</td><td style="padding:10px 0;text-align:right;font-weight:bold;color:#056aa8;">฿<?= number_format($netSatang / 100, 2) ?></td></tr>
</table>
<?php $btnUrl = abs_url('account/sales.php'); $btnText = 'ดูรายการขาย'; require __DIR__ . '/_button.php'; ?>
<p style="font-size:13px;color:#6b7686;">คำสั่งซื้อ <?= e($order['order_no']) ?> · รายได้จะโอนเข้าบัญชีตามรอบการโอน</p>
