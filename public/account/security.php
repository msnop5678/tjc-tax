<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ตั้งค่ายืนยันตัวตน 2 ขั้น (แอป Authenticator)
$me = Auth::requireLogin();
$uid = (int) $me['id'];
$enabled = (bool) $me['totp_enabled_at'];
$required = TwoFactor::requiredFor($me);
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$key = '2fa#' . $uid;
$errors = [];
$back = url('account/security.php');

if (is_post()) {
    verify_csrf();
    if ($mins = Auth::loginLockedMinutes($key, $ip)) {
        $errors['form'] = "กรอกรหัสผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
    } elseif (input('action') === 'enable' && !$enabled) {
        $secret = (string) ($_SESSION['totp_setup'] ?? '');
        if ($secret === '' || !TwoFactor::enable($uid, $secret, input('code'))) {
            Auth::recordLoginFailure($key, $ip);
            $errors['code'] = 'รหัสไม่ถูกต้อง ตรวจว่าเพิ่มกุญแจถูกต้อง และเวลาในโทรศัพท์ตั้งเป็นอัตโนมัติ';
        } else {
            unset($_SESSION['totp_setup']);
            Auth::clearLoginFailures($key);
            Auth::login($uid, true);       // session นี้ผ่าน 2 ขั้นแล้ว; อุปกรณ์อื่นที่ค้างอยู่จะถูกออกจากระบบ
            Notify::twoFactorChanged($uid, true, $ip);
            if ($me['role'] === 'admin') AdminLog::record($uid, AdminLog::page(), '2fa_enabled');
            flash('success', 'เปิดยืนยันตัวตน 2 ขั้นแล้ว อุปกรณ์อื่นที่เข้าสู่ระบบค้างไว้ถูกออกจากระบบ');
            redirect($back);
        }
    } elseif (input('action') === 'disable' && $enabled) {
        if (!Auth::verifyPassword($uid, (string) ($_POST['password'] ?? ''))) {
            $errors['password'] = 'รหัสผ่านไม่ถูกต้อง';
        }
        if (!TwoFactor::verifyUser($uid, input('code'))) {
            $errors['code'] = 'รหัส 6 หลักไม่ถูกต้อง';
        }
        if ($errors) {
            Auth::recordLoginFailure($key, $ip);
        } else {
            TwoFactor::disable($uid);
            Notify::twoFactorChanged($uid, false, $ip);
            if ($me['role'] === 'admin') AdminLog::record($uid, AdminLog::page(), '2fa_disabled');
            flash('success', 'ปิดยืนยันตัวตน 2 ขั้นแล้ว');
            redirect($back);
        }
    }
}

if (!$enabled) {
    $_SESSION['totp_setup'] ??= TwoFactor::newSecret();   // กุญแจใหม่ เก็บใน session จนกว่าจะยืนยันรหัสได้
    $secret = $_SESSION['totp_setup'];
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = 'ยืนยันตัวตน 2 ขั้น';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1>ยืนยันตัวตน 2 ขั้น</h1>
  <p>นอกจากรหัสผ่าน ต้องกรอกรหัส 6 หลักจากแอปในโทรศัพท์ด้วย ถ้ารหัสผ่านรั่ว คนอื่นก็ยังเข้าบัญชีไม่ได้</p>
</div></section>
<div class="container narrow-lg">
  <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
  <?php if ($enabled): ?>
    <div class="card">
      <h2 class="card-title">สถานะ: <span class="badge live">เปิดอยู่</span></h2>
      <p>เปิดใช้เมื่อ <?= e(thai_date($me['totp_enabled_at'])) ?> — ทุกครั้งที่เข้าสู่ระบบจะต้องกรอกรหัส 6 หลักจากแอป</p>
      <p class="muted small">เปลี่ยนโทรศัพท์: ปิดที่นี่ แล้วเปิดใหม่ด้วยโทรศัพท์เครื่องใหม่</p>
    </div>
    <div class="card danger-zone">
      <h2 class="card-title">ปิดยืนยันตัวตน 2 ขั้น</h2>
      <?php if ($required): ?><div class="alert alert-info">บัญชีแอดมินต้องเปิดไว้เสมอ ถ้าปิด ระบบจะให้ตั้งค่าใหม่ก่อนเข้าหน้าแอดมิน</div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="disable">
        <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
        <label class="field"><span>รหัสผ่าน</span>
          <input type="password" name="password" required autocomplete="current-password"><?= $err('password') ?></label>
        <label class="field"><span>รหัส 6 หลักจากแอป</span>
          <input type="text" name="code" required inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="otp-input"><?= $err('code') ?></label>
        <button class="btn btn-danger">ปิดยืนยันตัวตน 2 ขั้น</button>
      </form>
    </div>
  <?php else: ?>
    <?php if ($required): ?><div class="alert alert-info">บัญชีแอดมินต้องเปิดยืนยันตัวตน 2 ขั้นก่อนใช้งานหน้าแอดมิน</div><?php endif; ?>
    <div class="card">
      <h2 class="card-title">เปิดใช้งาน (ใช้เวลาประมาณ 1 นาที)</h2>
      <ol class="steps-list">
        <li>ติดตั้งแอป <strong>Google Authenticator</strong> หรือ <strong>Microsoft Authenticator</strong> ในโทรศัพท์ (ฟรี)</li>
        <li>ในแอป กด <strong>+</strong> → <strong>ป้อนคีย์การตั้งค่า</strong> (Enter a setup key) แล้วกรอก
          <div class="totp-key"><span>ชื่อบัญชี: <strong><?= e($GLOBALS['config']['app_name']) ?></strong></span>
            <span>คีย์: <code id="totp-secret"><?= e(TwoFactor::pretty($secret)) ?></code></span>
            <span>ประเภท: ตามเวลา (Time based)</span></div>
          <p class="small muted">เปิดหน้านี้ในโทรศัพท์? <a href="<?= e(TwoFactor::uri($secret, Auth::loginName($me['email']))) ?>">แตะที่นี่เพื่อเพิ่มเข้าแอปโดยตรง</a></p>
        </li>
        <li>กรอกรหัส 6 หลักที่แอปแสดง เพื่อยืนยันว่าตั้งค่าถูกต้อง</li>
      </ol>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="enable">
        <label class="field"><span>รหัส 6 หลัก</span>
          <input type="text" name="code" required inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="otp-input" placeholder="123456"><?= $err('code') ?></label>
        <button class="btn btn-primary">เปิดยืนยันตัวตน 2 ขั้น</button>
      </form>
      <p class="muted small">เก็บคีย์ด้านบนไว้ในที่ปลอดภัย (เช่น โปรแกรมจัดการรหัสผ่าน) ถ้าโทรศัพท์หาย ใช้คีย์นี้เพิ่มเข้าแอปในเครื่องใหม่ได้</p>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
