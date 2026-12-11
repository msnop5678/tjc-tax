<?php
/** @var string $toName @var string $officeName @var array $lead @var string $sourceLabel */
$subject = 'มีลูกค้าขอให้ติดต่อกลับ: ' . $lead['name'];
$preheader = str_limit((string) ($lead['message'] ?: 'ลูกค้าส่งคำขอติดต่อถึง ' . $officeName), 90);
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>มีลูกค้าส่งคำขอติดต่อถึง <strong><?= e($officeName) ?></strong> ผ่าน<?= e($sourceLabel) ?></p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;background:#f6f7f9;border-radius:8px;">
  <tr><td style="padding:14px 16px;font-size:14px;line-height:1.8;">
    <strong>ชื่อ:</strong> <?= e($lead['name']) ?><br>
    <?php if ($lead['phone']): ?><strong>โทร:</strong> <?= e($lead['phone']) ?><br><?php endif; ?>
    <?php if ($lead['email']): ?><strong>อีเมล:</strong> <?= e($lead['email']) ?><br><?php endif; ?>
    <?php if ($lead['message']): ?><strong>รายละเอียด:</strong><br><?= nl2br(e($lead['message'])) ?><?php endif; ?>
  </td></tr>
</table>
<?php $btnUrl = abs_url('account/leads.php'); $btnText = 'ดูคำขอทั้งหมด'; require __DIR__ . '/_button.php'; ?>
<p style="font-size:13px;color:#6b7686;">ลูกค้าที่ได้รับการติดต่อกลับภายใน 1 ชั่วโมง มีโอกาสตัดสินใจจ้างสูงกว่ามาก</p>
