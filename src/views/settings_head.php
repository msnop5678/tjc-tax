<?php
// หัวหน้าตั้งค่าบัญชี (ใช้ร่วม 5 หน้า): breadcrumb + หัวเรื่อง + แถบเลือกหน้าบนมือถือ
// ต้องกำหนด $setTitle, $setLead ก่อน require; $accPage มาจาก account_nav (ชื่อไฟล์หน้าปัจจุบัน)
$setTabs = ['name.php' => 'โปรไฟล์', 'email.php' => 'อีเมล', 'password.php' => 'รหัสผ่าน', 'security.php' => 'ยืนยัน 2 ขั้น', 'data.php' => 'ข้อมูลส่วนตัว'];
$setCur = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
?>
<nav class="set-tabs" aria-label="ตั้งค่าบัญชี">
  <?php foreach ($setTabs as $setFile => $setLabel): ?>
    <a href="<?= e(url('account/' . $setFile)) ?>"<?= $setFile === $setCur ? ' class="active" aria-current="page"' : '' ?>><?= e($setLabel) ?></a>
  <?php endforeach; ?>
</nav>
<script<?= nonce_attr() ?>>(function () {   // มือถือ: เลื่อนให้เห็นแท็บที่เลือกอยู่
  var box = document.currentScript.previousElementSibling, a = box.querySelector('.active');
  if (a) box.scrollLeft += a.getBoundingClientRect().left - box.getBoundingClientRect().left - (box.clientWidth - a.offsetWidth) / 2;
})();</script>
<header class="set-head">
  <div class="set-crumb">ตั้งค่าบัญชี › <?= e($setTabs[$setCur] ?? $setTitle) ?></div>
  <h1><?= e($setTitle) ?></h1>
  <?php if (!empty($setLead)): ?><p><?= $setLead ?></p><?php endif; ?>
</header>
