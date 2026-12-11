<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

// ขั้นที่ 2 ของการเข้าสู่ระบบ: กรอกรหัส 6 หลักจากแอป Authenticator
if (Auth::user()) redirect(url('account/'));

if (input('cancel') === '1') {
    unset($_SESSION['2fa_pending']);
    redirect(url('login.php'));
}

$p = TwoFactor::pending();
if (!$p) {
    flash('info', 'หมดเวลากรอกรหัส กรุณาเข้าสู่ระบบใหม่');
    redirect(url('login.php'));
}
$uid = (int) $p['uid'];
$key = '2fa#' . $uid;              // นับการกรอกผิดแยกต่อบัญชี (ใช้ตาราง login_attempts เดียวกับรหัสผ่าน)
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$error = null;

if (is_post()) {
    verify_csrf();
    if ($mins = Auth::loginLockedMinutes($key, $ip)) {
        $error = "กรอกรหัสผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
    } elseif (TwoFactor::verifyUser($uid, input('code'))) {
        Auth::clearLoginFailures($key);
        $next = safe_next((string) $p['next'], 'account/');
        Auth::login($uid, true);
        Auth::logAdminLogin();
        if ($u = Auth::user()) flash('info', 'เข้าสู่ระบบในฐานะ' . Auth::sideLabel($u) . ' — ' . $u['display_name']);
        redirect($next);
    } else {
        Auth::recordLoginFailure($key, $ip);
        $error = 'รหัสไม่ถูกต้องหรือหมดอายุแล้ว (รหัสเปลี่ยนทุก 30 วินาที และใช้ซ้ำไม่ได้)';
    }
}

$pageTitle = 'ยืนยันตัวตน 2 ขั้น';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container narrow">
  <div class="card auth-card">
    <h1>ยืนยันตัวตน 2 ขั้น</h1>
    <p class="muted">เปิดแอป Authenticator ในโทรศัพท์ แล้วกรอกรหัส 6 หลักของ <?= e($GLOBALS['config']['app_name']) ?></p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label class="field">
        <span>รหัส 6 หลัก</span>
        <input type="text" name="code" required autofocus inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
               autocomplete="one-time-code" class="otp-input" placeholder="123456">
      </label>
      <button class="btn btn-primary btn-block">ยืนยัน</button>
    </form>
    <p class="center small"><a href="<?= e(url('login-2fa.php')) ?>?cancel=1">ยกเลิก / เข้าสู่ระบบด้วยบัญชีอื่น</a></p>
    <p class="muted small center">โทรศัพท์หายหรือลบแอปไปแล้ว? ติดต่อผู้ดูแลระบบเพื่อรีเซ็ต</p>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
