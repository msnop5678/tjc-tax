<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$next = safe_next(input('next'), 'account/');
if (Auth::user()) redirect($next);

$error = null;
$email = (string) ($_SESSION['login_prefill'] ?? '');   // มาจากหน้าสมัครที่เพิ่งยืนยันเสร็จ
unset($_SESSION['login_prefill']);

if (is_post()) {
    verify_csrf();
    $email = mb_strtolower(input('email'));
    $key = Auth::emailForLogin($email);   // อีเมล/ชื่อผู้ใช้/เบอร์ → บัญชีเดียวกันนับการเดาผิดร่วมกัน

    // จำกัดการเดารหัสผ่าน: นับใน DB ตามชื่อบัญชีและ IP (ลบคุกกี้แล้วก็ยังนับต่อ)
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if ($mins = Auth::loginLockedMinutes($key, $ip)) {
        $error = "ลองเข้าสู่ระบบผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที หรือใช้ \"ลืมรหัสผ่าน\"";
    } else {
        $id = Auth::attempt($email, (string) ($_POST['password'] ?? ''));
        if ($id) {
            Auth::clearLoginFailures($key);
            // ขั้นที่ 2: รหัส 6 หลักทางอีเมล — ข้ามได้ถ้าเครื่องนี้เคยกรอกรหัสของบัญชีนี้แล้ว (จดจำไว้)
            $need2fa = TwoFactor::neededForId($id);
            if ($need2fa && !TwoFactor::isTrusted($id)) TwoFactor::begin($id, $next);
            Auth::login($id, $need2fa);
            $_SESSION['mfa_trusted'] = $need2fa;
            Auth::logAdminLogin();
            if ($u = Auth::user()) flash('info', 'เข้าสู่ระบบในฐานะ' . Auth::sideLabel($u) . ' — ' . $u['display_name']);
            redirect($next);
        }
        Auth::recordLoginFailure($key, $ip);
        $error = 'อีเมล/เบอร์โทร หรือรหัสผ่านไม่ถูกต้อง';
    }
}

$pageTitle = 'เข้าสู่ระบบ';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container narrow">
  <div class="card auth-card">
    <h1>เข้าสู่ระบบ</h1>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <label class="field">
        <span>อีเมล หรือ เบอร์โทร</span>
        <input type="text" name="email" value="<?= e($email) ?>" required autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="you@example.com หรือ 081 234 5678">
      </label>
      <div class="field auth-pw">
        <label for="login-pw">รหัสผ่าน</label>
        <input type="password" id="login-pw" name="password" required autocomplete="current-password">
        <a class="auth-forgot" href="<?= e(url('forgot-password.php')) ?>">ลืมรหัสผ่าน?</a>
      </div>
      <button class="btn btn-primary btn-block">เข้าสู่ระบบ</button>
    </form>
    <div class="auth-alt"><span>ยังไม่มีบัญชี?</span><a class="btn btn-outline btn-block" href="<?= e(url('register.php')) ?>">สมัครสมาชิก</a></div>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
