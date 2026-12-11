<?php
/** @var string $toName @var string $newEmail */
$subject = 'อีเมลของบัญชีถูกเปลี่ยนแล้ว';
$preheader = 'แจ้งเพื่อความปลอดภัย';
// ปิดบังอีเมลใหม่บางส่วน (ส่งไปอีเมลเดิมซึ่งอาจไม่ใช่เจ้าของแล้ว)
[$local, $domain] = explode('@', $newEmail, 2) + ['', ''];
$masked = mb_substr($local, 0, 2) . str_repeat('•', max(1, mb_strlen($local) - 2)) . '@' . $domain;
?>
<p>สวัสดีคุณ <?= e($toName) ?></p>
<p>อีเมลสำหรับเข้าสู่ระบบบัญชีของคุณถูกเปลี่ยนเป็น <strong><?= e($masked) ?></strong> แล้ว ต่อจากนี้การแจ้งเตือนทั้งหมดจะส่งไปที่อีเมลใหม่</p>
<p style="font-size:13px;color:#6b7686;">ถ้าคุณไม่ได้เป็นผู้เปลี่ยน กรุณาติดต่อเราทันทีที่ <?= e(abs_url('contact.php')) ?></p>
