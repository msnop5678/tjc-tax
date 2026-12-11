<?php
/** @var string $toName @var array $msg (name, email, phone, topic_label, message) */
$subject = 'ข้อความติดต่อใหม่: ' . $msg['topic_label'] . ' — ' . $msg['name'];
$preheader = str_limit(preg_replace('/\s+/', ' ', $msg['message']), 90);
?>
<p>มีข้อความใหม่จากฟอร์มติดต่อเรา</p>
<p><strong>เรื่อง:</strong> <?= e($msg['topic_label']) ?><br>
  <strong>จาก:</strong> <?= e($msg['name']) ?>
  <?php if ($msg['email']): ?> · <?= e($msg['email']) ?><?php endif; ?>
  <?php if ($msg['phone']): ?> · <?= e($msg['phone']) ?><?php endif; ?></p>
<p style="white-space:pre-line;border-left:3px solid #b88e2f;padding-left:12px;"><?= e($msg['message']) ?></p>
<?php $btnUrl = abs_url('admin/messages.php'); $btnText = 'เปิดกล่องข้อความ'; require __DIR__ . '/_button.php'; ?>
