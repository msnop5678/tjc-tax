<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$token = input('token');
$valid = PasswordReset::check($token) !== null;
$error = null;

if (is_post() && $valid) {
    verify_csrf();
    $pw = (string) ($_POST['password'] ?? '');
    if (strlen($pw) < 8) $error = 'รหัสผ่านอย่างน้อย 8 ตัวอักษร';
    elseif ($pw !== ($_POST['password_confirm'] ?? '')) $error = 'รหัสผ่านไม่ตรงกัน';
    else {
        $uid = PasswordReset::complete($token, $pw);
        if ($uid) {
            flash('success', 'ตั้งรหัสผ่านใหม่เรียบร้อย');
            // เปิด 2FA ไว้: รหัสผ่านใหม่อย่างเดียวยังไม่พอ ต้องกรอกรหัส 6 หลักจากแอปด้วย
            if (TwoFactor::enabled($uid)) TwoFactor::begin($uid, 'account/');
            Auth::login($uid, false);
            redirect('account/');
        }
        $valid = false;
    }
}

$pageTitle = 'ตั้งรหัสผ่านใหม่';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container narrow">
  <div class="card auth-card">
    <h1>ตั้งรหัสผ่านใหม่</h1>
    <?php if (!$valid): ?>
      <div class="alert alert-error">ลิงก์นี้ไม่ถูกต้อง หมดอายุ หรือถูกใช้ไปแล้ว</div>
      <a class="btn btn-primary btn-block" href="<?= e(url('forgot-password.php')) ?>">ขอลิงก์ใหม่</a>
    <?php else: ?>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <label class="field"><span>รหัสผ่านใหม่</span><input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
        <label class="field"><span>ยืนยันรหัสผ่านใหม่</span><input type="password" name="password_confirm" required autocomplete="new-password"></label>
        <button class="btn btn-primary btn-block">บันทึกรหัสผ่านใหม่</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
