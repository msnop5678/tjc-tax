<?php
/** @var string $toName @var string $targetName @var int $rating @var string $comment @var string $reviewer @var string $targetUrl */
$subject = 'รีวิวใหม่ ' . str_repeat('★', $rating) . ' สำหรับ ' . $targetName;
$preheader = $comment !== '' ? str_limit($comment, 90) : 'จากคุณ ' . $reviewer;
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>คุณ <?= e($reviewer) ?> ให้คะแนน <strong style="color:#e0a100;"><?= str_repeat('★', $rating) . str_repeat('☆', 5 - $rating) ?></strong> สำหรับ <?= e($targetName) ?></p>
<?php if ($comment !== ''): ?><p style="background:#f6f7f9;padding:12px 14px;border-radius:8px;">"<?= nl2br(e($comment)) ?>"</p><?php endif; ?>
<?php $btnUrl = $targetUrl; $btnText = 'ดูรีวิว'; require __DIR__ . '/_button.php'; ?>
