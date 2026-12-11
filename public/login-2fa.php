<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

// ขั้นที่ 2 ของการเข้าสู่ระบบ: กรอกรหัส 6 หลักที่ส่งไปทางอีเมล
if (Auth::user()) redirect(url('account/'));

if (input('cancel') === '1') {
    unset($_SESSION['2fa_pending'], $_SESSION['otp']['login']);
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
$error = $_SESSION['2fa_send_error'] ?? null;
unset($_SESSION['2fa_send_error']);
$notice = null;

if (is_post()) {
    verify_csrf();
    if (input('action') === 'resend') {
        $error = TwoFactor::sendCode($uid, 'login');
        if (!$error) $notice = 'ส่งรหัสใหม่แล้ว รหัสเดิมใช้ไม่ได้อีก';
    } elseif ($mins = Auth::loginLockedMinutes($key, $ip)) {
        $error = "กรอกรหัสผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
    } elseif (TwoFactor::checkCode($uid, 'login', input('code'))) {
        Auth::clearLoginFailures($key);
        $next = safe_next((string) $p['next'], 'account/');
        Auth::login($uid, true);
        $_SESSION['mfa_trusted'] = false;
        if (input('remember') === '1') TwoFactor::trustDevice($uid);   // ครั้งต่อไปเครื่องนี้ไม่ต้องกรอกรหัส
        Auth::logAdminLogin();
        if ($u = Auth::user()) flash('info', 'เข้าสู่ระบบในฐานะ' . Auth::sideLabel($u) . ' — ' . $u['display_name']);
        redirect($next);
    } else {
        Auth::recordLoginFailure($key, $ip);
        $error = 'รหัสไม่ถูกต้องหรือหมดอายุแล้ว — ตรวจรหัสในอีเมลล่าสุด หรือกด "ส่งรหัสใหม่"';
    }
}

$st = Database::pdo()->prepare('SELECT email FROM users WHERE id = ?');
$st->execute([$uid]);
$masked = TwoFactor::maskEmail((string) $st->fetchColumn());
$wait = TwoFactor::resendWait('login');

$pageTitle = 'ยืนยันตัวตน 2 ขั้น';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container narrow">
  <div class="card auth-card">
    <h1>กรอกรหัสจากอีเมล</h1>
    <p class="muted">เราส่งรหัส 6 หลักไปที่ <strong><?= e($masked) ?></strong> แล้ว รหัสใช้ได้ <?= intdiv(TwoFactor::CODE_TTL, 60) ?> นาที</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($notice): ?><div class="alert alert-success"><?= e($notice) ?></div><?php endif; ?>
    <?= TwoFactor::devNotice('login') ?>
    <form method="post">
      <?= csrf_field() ?>
      <label class="field">
        <span>รหัส 6 หลัก</span>
        <input type="text" name="code" required autofocus inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
               autocomplete="one-time-code" class="otp-input" placeholder="123456">
      </label>
      <label class="check otp-remember"><input type="checkbox" name="remember" value="1" checked>
        <span>จดจำเครื่องนี้ <?= TwoFactor::TRUST_DAYS ?> วัน — ครั้งต่อไปเข้าสู่ระบบจากเครื่องนี้ไม่ต้องกรอกรหัส<br><small class="muted">อย่าเลือกถ้าเป็นเครื่องสาธารณะหรือเครื่องของคนอื่น</small></span></label>
      <button class="btn btn-primary btn-block">ยืนยัน</button>
    </form>
    <form method="post" class="center otp-resend">
      <?= csrf_field() ?>
      <span class="muted small">ไม่ได้รับอีเมล? ดูในโฟลเดอร์ Junk / สแปม หรือ</span>
      <button class="linklike small" name="action" value="resend"<?= $wait ? ' disabled title="รอ ' . $wait . ' วินาที"' : '' ?>>ส่งรหัสใหม่<?= $wait ? " (รอ {$wait} วินาที)" : '' ?></button>
    </form>
    <p class="center small"><a href="<?= e(url('login-2fa.php')) ?>?cancel=1">ยกเลิก / เข้าสู่ระบบด้วยบัญชีอื่น</a></p>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
