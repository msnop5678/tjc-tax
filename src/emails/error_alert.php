<?php
/** @var array $info @var bool $dbDown — แจ้งแอดมินเมื่อเว็บมี error (ไม่ใส่ stack trace ในอีเมล: อาจมีข้อมูลส่วนตัว ดูได้ในไฟล์ log) */
$subject = '[แจ้งเตือน] เว็บมีข้อผิดพลาด' . ($dbDown ? ' — เชื่อมต่อฐานข้อมูลไม่ได้' : '') . ' (' . $info['ref'] . ')';
$preheader = mb_substr($info['message'], 0, 90);
$row = fn(string $k, string $v) => '<tr><td style="padding:4px 10px 4px 0;color:#6b7686;white-space:nowrap;vertical-align:top;">' . e($k) . '</td><td style="padding:4px 0;word-break:break-word;">' . e($v) . '</td></tr>';
?>
<p>ระบบพบข้อผิดพลาดที่ผู้ใช้เห็นเป็นหน้า "ระบบขัดข้อง" (500)</p>
<?php if ($dbDown): ?><p style="background:#fbece8;color:#b4432f;padding:12px 14px;border-radius:8px;"><strong>เชื่อมต่อฐานข้อมูลไม่ได้</strong> — ทั้งเว็บน่าจะใช้งานไม่ได้ ตรวจว่า MariaDB/MySQL ยังทำงานอยู่</p><?php endif; ?>
<table style="font-size:14px;border-collapse:collapse;margin:12px 0;">
  <?= $row('รหัสอ้างอิง', $info['ref']) ?>
  <?= $row('เวลา', $info['time']) ?>
  <?= $row('ข้อความ', $info['message']) ?>
  <?= $row('ชนิด', $info['type']) ?>
  <?= $row('ตำแหน่ง', $info['where']) ?>
  <?= $row('หน้า', $info['url']) ?>
  <?= $row('ผู้ใช้ (id) / IP', $info['user'] . ' / ' . $info['ip']) ?>
</table>
<p style="font-size:13px;color:#6b7686;">รายละเอียดเต็ม (stack trace) อยู่ในไฟล์ storage/logs/errors-<?= e(substr($info['time'], 0, 7)) ?>.log บนเซิร์ฟเวอร์ — ค้นด้วยรหัสอ้างอิง<br>
error เดียวกันจะแจ้งซ้ำไม่เกิน 1 ครั้งต่อ <?= (int) $GLOBALS['config']['alerts']['repeat_minutes'] ?> นาที</p>
