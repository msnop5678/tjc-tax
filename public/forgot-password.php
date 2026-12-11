<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (Auth::user()) redirect('account/');
$sent = false;
$email = '';
$error = null;

if (is_post()) {
    verify_csrf();
    $email = mb_strtolower(trim(input('email')));
    $isPhone = Auth::isPhoneLogin($email);
    $target = $isPhone ? Auth::emailForLogin($email) : $email;   // เบอร์ → อีเมลของบัญชีนั้น (ลิงก์ส่งทางอีเมลเสมอ)
    $tries = array_filter($_SESSION['reset_tries'] ?? [], fn($t) => $t > time() - 3600);
    if (!$isPhone && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'อีเมลหรือเบอร์โทรไม่ถูกต้อง';
    } elseif (count($tries) >= 5) {
        $error = 'ขอลิงก์บ่อยเกินไป กรุณาลองใหม่ภายหลัง';
    } else {
        $tries[] = time();
        $_SESSION['reset_tries'] = $tries;
        if (filter_var($target, FILTER_VALIDATE_EMAIL) && Auth::hasEmail($target)) PasswordReset::request($target);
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
      <div class="alert alert-success">ถ้ามีบัญชีที่ใช้<?= $isPhone ? 'เบอร์' : 'อีเมล' ?> <strong><?= e($email) ?></strong> เราได้ส่งลิงก์ตั้งรหัสผ่านใหม่ไปที่อีเมลของบัญชีแล้ว กรุณาตรวจสอบกล่องจดหมาย (และโฟลเดอร์สแปม) ลิงก์ใช้ได้ <?= PasswordReset::TTL_MINUTES ?> นาที</div>
      <p class="center small"><a href="<?= e(url('login.php')) ?>">กลับไปหน้าเข้าสู่ระบบ</a></p>
    <?php else: ?>
      <p class="muted">กรอกอีเมล หรือเบอร์โทรที่ผูกกับบัญชี เราจะส่งลิงก์สำหรับตั้งรหัสผ่านใหม่ให้</p>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <label class="field"><span>อีเมล หรือ เบอร์โทร</span><input type="text" name="email" value="<?= e($email) ?>" required autocomplete="username" autocapitalize="none" spellcheck="false"></label>
        <button class="btn btn-primary btn-block">ส่งลิงก์ตั้งรหัสผ่านใหม่</button>
      </form>
      <p class="center small"><a href="<?= e(url('login.php')) ?>">กลับไปหน้าเข้าสู่ระบบ</a></p>
    <?php endif; ?>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
