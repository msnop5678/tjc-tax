<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (Auth::user()) redirect('account/');
$sent = false;
$email = '';
$error = null;

if (is_post()) {
    verify_csrf();
    $email = mb_strtolower(input('email'));
    $tries = array_filter($_SESSION['reset_tries'] ?? [], fn($t) => $t > time() - 3600);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'อีเมลไม่ถูกต้อง';
    } elseif (count($tries) >= 5) {
        $error = 'ขอลิงก์บ่อยเกินไป กรุณาลองใหม่ภายหลัง';
    } else {
        $tries[] = time();
        $_SESSION['reset_tries'] = $tries;
        PasswordReset::request($email);
        $sent = true;   // ตอบเหมือนกันเสมอ ไม่ว่าจะมีอีเมลนี้หรือไม่
    }
}

$pageTitle = 'ลืมรหัสผ่าน';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container narrow">
  <div class="card auth-card">
    <h1>ลืมรหัสผ่าน</h1>
    <?php if ($sent): ?>
      <div class="alert alert-success">ถ้ามีบัญชีที่ใช้อีเมล <strong><?= e($email) ?></strong> เราได้ส่งลิงก์ตั้งรหัสผ่านใหม่ไปแล้ว กรุณาตรวจสอบกล่องจดหมาย (และโฟลเดอร์สแปม) ลิงก์ใช้ได้ <?= PasswordReset::TTL_MINUTES ?> นาที</div>
      <p class="center small"><a href="<?= e(url('login.php')) ?>">กลับไปหน้าเข้าสู่ระบบ</a></p>
    <?php else: ?>
      <p class="muted">กรอกอีเมลที่ใช้สมัครสมาชิก เราจะส่งลิงก์สำหรับตั้งรหัสผ่านใหม่ให้</p>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <label class="field"><span>อีเมล</span><input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email"></label>
        <button class="btn btn-primary btn-block">ส่งลิงก์ตั้งรหัสผ่านใหม่</button>
      </form>
      <p class="center small"><a href="<?= e(url('login.php')) ?>">กลับไปหน้าเข้าสู่ระบบ</a></p>
    <?php endif; ?>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
