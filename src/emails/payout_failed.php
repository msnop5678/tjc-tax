<?php
/** @var string $toName @var array $payout */
$subject = 'โอนรายได้ไม่สำเร็จ กรุณาตรวจสอบบัญชีรับเงิน';
$preheader = str_limit((string) $payout['failure_reason'], 90);
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>เราโอนรายได้ ฿<?= number_format($payout['net_satang'] / 100, 2) ?> เข้าบัญชีของคุณไม่สำเร็จ ด้วยเหตุผล:</p>
<p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;"><?= nl2br(e((string) $payout['failure_reason'])) ?></p>
<p>กรุณาตรวจสอบชื่อบัญชี ธนาคาร และเลขที่บัญชีให้ถูกต้อง ยอดนี้ไม่ได้หายไปไหน จะรวมเข้ารอบโอนถัดไปโดยอัตโนมัติหลังบัญชีได้รับการยืนยัน</p>
<?php $btnUrl = abs_url('account/seller.php'); $btnText = 'ตรวจสอบบัญชีรับเงิน'; require __DIR__ . '/_button.php'; ?>
