<?php
/** @var string $toName @var array $payout */
$subject = 'โอนรายได้แล้ว ฿' . number_format($payout['net_satang'] / 100, 2);
$preheader = 'รายได้จากการขาย ' . (int) $payout['item_count'] . ' รายการ โอนเข้าบัญชีของคุณแล้ว';
$banks = Shop::banks();
$row = fn(string $k, string $v, bool $b = false) => '<tr><td style="padding:6px 0;color:#6b7686;">' . e($k) . '</td><td style="padding:6px 0;text-align:right;' . ($b ? 'font-weight:bold;color:#0f6b5c;' : '') . '">' . e($v) . '</td></tr>';
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>เราโอนรายได้จากการขายไฟล์เข้าบัญชีของคุณแล้ว</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;border-collapse:collapse;">
  <?= $row('ยอดขายช่วง', thai_date($payout['period_start']) . ' – ' . thai_date($payout['period_end'])) ?>
  <?= $row('จำนวนรายการ', number_format((int) $payout['item_count']) . ' รายการ') ?>
  <?= $row('รายได้หลังหักค่าธรรมเนียม', '฿' . number_format($payout['gross_satang'] / 100, 2)) ?>
  <?php if ((int) $payout['wht_satang'] > 0): ?>
    <?= $row('ภาษีหัก ณ ที่จ่าย ' . rtrim(rtrim((string) $payout['wht_rate'], '0'), '.') . '%', '−฿' . number_format($payout['wht_satang'] / 100, 2)) ?>
  <?php endif; ?>
  <?= $row('ยอดโอนสุทธิ', '฿' . number_format($payout['net_satang'] / 100, 2), true) ?>
  <?= $row('เข้าบัญชี', ($banks[$payout['bank_code']] ?? $payout['bank_code']) . ' xxx' . substr((string) $payout['bank_account'], -4)) ?>
  <?= $row('วันที่โอน', thai_date($payout['paid_at'])) ?>
  <?php if ($payout['transfer_ref']): ?><?= $row('เลขอ้างอิง', (string) $payout['transfer_ref']) ?><?php endif; ?>
</table>
<?php if ($payout['wht_doc_no']): ?>
  <p>หนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ) เลขที่ <?= e($payout['wht_doc_no']) ?> ใช้ประกอบการยื่นภาษีเงินได้ประจำปีของคุณ</p>
  <?php $btnUrl = abs_url('account/wht-cert.php?id=' . (int) $payout['id']); $btnText = 'ดู / พิมพ์ 50 ทวิ'; require __DIR__ . '/_button.php'; ?>
<?php else: ?>
  <?php $btnUrl = abs_url('account/payouts.php'); $btnText = 'ดูประวัติการโอน'; require __DIR__ . '/_button.php'; ?>
<?php endif; ?>
