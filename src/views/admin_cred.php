<?php
// ข้อมูลเข้าสู่ระบบที่แอดมินเพิ่งสร้าง/ตั้งให้ — แสดงครั้งเดียว (รหัสผ่านเก็บแบบเข้ารหัสทางเดียว ดูย้อนหลังไม่ได้)
$cred = $_SESSION['adm_cred'] ?? null;
unset($_SESSION['adm_cred']);
if (is_array($cred)): ?>
<section class="card cred-box" role="status">
  <h3><?= e($cred['title']) ?>: <a class="pill-link" href="<?= e(url('admin/user.php')) ?>?id=<?= (int) $cred['id'] ?>"><?= e($cred['name']) ?></a></h3>
  <dl class="uv-dl">
    <dt>เข้าสู่ระบบด้วย</dt><dd class="mono"><?= e($cred['login']) ?></dd>
    <dt>รหัสผ่าน</dt><dd class="mono"><?= e($cred['password']) ?></dd>
  </dl>
  <p class="muted small">คัดลอกเก็บไว้ตอนนี้ — รหัสผ่านแสดงครั้งเดียว ถ้าลืมให้ตั้งใหม่ที่หน้าผู้ใช้</p>
</section>
<?php endif; ?>
