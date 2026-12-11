<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ตั้งค่ายืนยันตัวตน 2 ขั้น (รหัส 6 หลักทางอีเมล)
$me = Auth::requireLogin();
$uid = (int) $me['id'];
$enabled = (bool) $me['totp_enabled_at'];
$required = TwoFactor::requiredFor($me);
$hasEmail = Auth::hasEmail($me['email']);
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$key = '2fa#' . $uid;
$errors = [];
$notice = null;
$back = url('account/security.php');
$purpose = $enabled ? 'disable' : 'enable';

if (is_post()) {
    verify_csrf();
    $action = input('action');
    if ($action === 'send' && !$required && $hasEmail) {
        if ($e = TwoFactor::sendCode($uid, $purpose)) $errors['form'] = $e;
        else $notice = 'ส่งรหัสไปที่ ' . TwoFactor::maskEmail($me['email']) . ' แล้ว';
    } elseif ($mins = Auth::loginLockedMinutes($key, $ip)) {
        $errors['form'] = "กรอกรหัสผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
    } elseif ($action === 'enable' && !$enabled && !$required) {
        if (!TwoFactor::checkCode($uid, 'enable', input('code'))) {
            Auth::recordLoginFailure($key, $ip);
            $errors['code'] = 'รหัสไม่ถูกต้องหรือหมดอายุแล้ว';
        } else {
            Auth::clearLoginFailures($key);
            TwoFactor::enable($uid);
            Auth::login($uid, true);       // session นี้ผ่าน 2 ขั้นแล้ว; อุปกรณ์อื่นที่ค้างอยู่จะถูกออกจากระบบ
            Notify::twoFactorChanged($uid, true, $ip);
            flash('success', 'เปิดยืนยันตัวตน 2 ขั้นแล้ว อุปกรณ์อื่นที่เข้าสู่ระบบค้างไว้ถูกออกจากระบบ');
            redirect($back);
        }
    } elseif ($action === 'disable' && $enabled && !$required) {
        // ตรวจรหัสอีเมลเฉพาะเมื่อรหัสผ่านถูก (รหัสอีเมลใช้ได้ครั้งเดียว ไม่ให้เสียไปเพราะพิมพ์รหัสผ่านผิด)
        if (!Auth::verifyPassword($uid, (string) ($_POST['password'] ?? ''))) $errors['password'] = 'รหัสผ่านไม่ถูกต้อง';
        elseif (!TwoFactor::checkCode($uid, 'disable', input('code'))) $errors['code'] = 'รหัสไม่ถูกต้องหรือหมดอายุแล้ว';
        if ($errors) {
            Auth::recordLoginFailure($key, $ip);
        } else {
            TwoFactor::disable($uid);
            Notify::twoFactorChanged($uid, false, $ip);
            flash('success', 'ปิดยืนยันตัวตน 2 ขั้นแล้ว');
            redirect($back);
        }
    }
}

$sent = isset($_SESSION['otp'][$purpose]);
$wait = TwoFactor::resendWait($purpose);
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';
$sendBtn = fn(string $label) => '<button class="btn btn-ghost" name="action" value="send" form="otp-send"' . ($wait ? ' disabled' : '') . '>' . e($label) . ($wait ? " ({$wait} วิ)" : '') . '</button>';

$pageTitle = 'ยืนยันตัวตน 2 ขั้น';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1>ยืนยันตัวตน 2 ขั้น</h1>
  <p>นอกจากรหัสผ่าน ทุกครั้งที่เข้าสู่ระบบต้องกรอกรหัส 6 หลักที่เราส่งไปทางอีเมลด้วย ถ้ารหัสผ่านรั่ว คนอื่นก็ยังเข้าบัญชีไม่ได้</p>
</div></section>
<div class="container narrow-lg">
  <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
  <?php if ($notice): ?><div class="alert alert-success"><?= e($notice) ?></div><?php endif; ?>

  <?php if ($required): ?>
    <div class="card">
      <h2 class="card-title">สถานะ: <span class="badge live">เปิดอยู่เสมอ</span></h2>
      <p>บัญชีแอดมินต้องกรอกรหัส 6 หลักที่ส่งไปที่ <strong><?= e($hasEmail ? TwoFactor::maskEmail($me['email']) : '-') ?></strong> ทุกครั้งที่เข้าสู่ระบบ ปิดไม่ได้</p>
      <?php if (!$hasEmail): ?><div class="alert alert-error">บัญชีนี้ยังไม่มีอีเมล จะเข้าสู่ระบบครั้งหน้าไม่ได้ — <a href="<?= e(url('account/email.php')) ?>">เพิ่มอีเมลตอนนี้</a></div><?php endif; ?>
    </div>

  <?php elseif (!$hasEmail): ?>
    <div class="card">
      <h2 class="card-title">ต้องมีอีเมลก่อน</h2>
      <p>บัญชีนี้สมัครด้วยชื่อผู้ใช้ จึงยังไม่มีอีเมลให้ส่งรหัส</p>
      <a class="btn btn-primary" href="<?= e(url('account/email.php')) ?>">เพิ่มอีเมล</a>
    </div>

  <?php elseif ($enabled): ?>
    <div class="card">
      <h2 class="card-title">สถานะ: <span class="badge live">เปิดอยู่</span></h2>
      <p>เปิดใช้เมื่อ <?= e(thai_date($me['totp_enabled_at'])) ?> — รหัสจะส่งไปที่ <strong><?= e(TwoFactor::maskEmail($me['email'])) ?></strong></p>
      <p class="muted small">เปลี่ยนอีเมลได้ที่ <a href="<?= e(url('account/email.php')) ?>">เปลี่ยนอีเมล</a> รหัสครั้งถัดไปจะส่งไปที่อีเมลใหม่</p>
    </div>
    <div class="card danger-zone">
      <h2 class="card-title">ปิดยืนยันตัวตน 2 ขั้น</h2>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
        <label class="field"><span>รหัสผ่าน</span>
          <input type="password" name="password" autocomplete="current-password"><?= $err('password') ?></label>
        <label class="field"><span>รหัส 6 หลักจากอีเมล</span>
          <span class="otp-row"><input type="text" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="otp-input" placeholder="123456"><?= $sendBtn($sent ? 'ส่งรหัสใหม่' : 'ส่งรหัส') ?></span><?= $err('code') ?></label>
        <button class="btn btn-danger" name="action" value="disable">ปิดยืนยันตัวตน 2 ขั้น</button>
      </form>
    </div>

  <?php else: ?>
    <div class="card">
      <h2 class="card-title">เปิดใช้งาน</h2>
      <ol class="steps-list">
        <li>กด <strong>ส่งรหัส</strong> เราจะส่งรหัส 6 หลักไปที่ <strong><?= e(TwoFactor::maskEmail($me['email'])) ?></strong></li>
        <li>กรอกรหัสจากอีเมล แล้วกด <strong>เปิดยืนยันตัวตน 2 ขั้น</strong></li>
      </ol>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <label class="field"><span>รหัส 6 หลักจากอีเมล</span>
          <span class="otp-row"><input type="text" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="otp-input" placeholder="123456"><?= $sendBtn($sent ? 'ส่งรหัสใหม่' : 'ส่งรหัส') ?></span><?= $err('code') ?></label>
        <button class="btn btn-primary" name="action" value="enable">เปิดยืนยันตัวตน 2 ขั้น</button>
      </form>
      <p class="muted small">ไม่ได้รับอีเมล? ดูในโฟลเดอร์ Junk / สแปม รหัสใช้ได้ <?= intdiv(TwoFactor::CODE_TTL, 60) ?> นาที</p>
    </div>
  <?php endif; ?>
  <?php /* ปุ่มส่งรหัสอยู่ในฟอร์มแยก: กด Enter ในช่องรหัสจะไม่ไปกดปุ่มส่งรหัส */ ?>
  <form method="post" id="otp-send" hidden><?= csrf_field() ?></form>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
