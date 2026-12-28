<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ตั้งค่าบัญชี › อีเมล — เปลี่ยน/เพิ่มอีเมลด้วยรหัส 6 หลักที่ส่งไปที่อีเมลใหม่ (แบบเดียวกับตอนสมัคร)
// ขั้น 1: อีเมลใหม่ + รหัสผ่านปัจจุบัน → ส่งรหัส  ขั้น 2: กรอกรหัส → เปลี่ยนทันที + แจ้งอีเมลเดิม
$me = Auth::requireLogin();
$uid = (int) $me['id'];
$hasEmail = Auth::hasEmail($me['email']);
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$errors = [];
$newEmail = '';
$notice = null;
const EMAIL_CHANGE_TTL = 1800;

$pending = $_SESSION['email_change'] ?? null;
if (!is_array($pending) || (int) $pending['uid'] !== $uid || time() - (int) $pending['at'] > EMAIL_CHANGE_TTL) {
    unset($_SESSION['email_change']);
    $pending = null;
}

if (is_post()) {
    verify_csrf();
    $action = input('action');
    $key = 'email#' . $uid;
    if ($action === 'cancel') {
        unset($_SESSION['email_change'], $_SESSION['otp']['email_change']);
        redirect('account/email.php');
    } elseif ($pending && $action === 'resend') {
        $errors['form'] = TwoFactor::sendCodeTo($uid, $pending['email'], $me['display_name'], 'email_change');
        if (!$errors['form']) { unset($errors['form']); $notice = 'ส่งรหัสใหม่แล้ว รหัสเดิมใช้ไม่ได้อีก'; }
    } elseif ($pending && $action === 'verify') {
        if ($mins = Auth::loginLockedMinutes($key, $ip)) {
            $errors['code'] = "กรอกรหัสผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
        } elseif (!TwoFactor::checkCode($uid, 'email_change', input('code'))) {
            Auth::recordLoginFailure($key, $ip);
            $errors['code'] = 'รหัสไม่ถูกต้องหรือหมดอายุแล้ว — ตรวจรหัสในอีเมลล่าสุด หรือกด "ส่งรหัสใหม่"';
        } else {
            Auth::clearLoginFailures($key);
            unset($_SESSION['email_change']);
            if (Auth::emailExists($pending['email'])) {
                flash('error', 'อีเมลนี้มีผู้ใช้แล้ว กรุณาใช้อีเมลอื่น');
                redirect('account/email.php');
            }
            $pdo = Database::pdo();
            $pdo->prepare('UPDATE users SET email = ?, email_verified_at = NOW() WHERE id = ?')->execute([$pending['email'], $uid]);
            $pdo->prepare('UPDATE email_verifications SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$uid]);   // ลิงก์เก่าที่ค้างใช้ไม่ได้อีก
            if ($hasEmail) Mail::queue($me['email'], $me['display_name'], 'email_changed', ['newEmail' => $pending['email']]);   // แจ้งอีเมลเดิม เผื่อไม่ได้เป็นคนเปลี่ยน
            flash('success', ($hasEmail ? 'เปลี่ยนอีเมลเป็น ' : 'เพิ่มอีเมล ') . $pending['email'] . ' แล้ว — ครั้งต่อไปเข้าสู่ระบบด้วยอีเมลนี้');
            redirect('account/email.php');
        }
    } elseif ($action !== 'resend' && $action !== 'verify') {
        $newEmail = mb_strtolower(trim(input('email')));
        if ($mins = Auth::loginLockedMinutes($me['email'], $ip)) {
            $errors['form'] = "ใส่รหัสผ่านผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
        } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL) || strlen($newEmail) > 191 || !Auth::hasEmail($newEmail)) {
            $errors['email'] = 'อีเมลไม่ถูกต้อง';
        } elseif ($newEmail === $me['email']) {
            $errors['email'] = 'เป็นอีเมลเดิมของบัญชีนี้อยู่แล้ว';
        } elseif (Auth::emailExists($newEmail)) {
            $errors['email'] = 'อีเมลนี้มีผู้ใช้แล้ว';
        } elseif (!Auth::verifyPassword($uid, (string) ($_POST['password'] ?? ''))) {
            $errors['password'] = 'รหัสผ่านไม่ถูกต้อง';
            Auth::recordLoginFailure($me['email'], $ip);
        } else {
            unset($_SESSION['otp']['email_change']);   // อีเมลใหม่ = ขอรหัสได้ทันที
            $_SESSION['email_change'] = ['uid' => $uid, 'email' => $newEmail, 'at' => time()];
            $sendErr = TwoFactor::sendCodeTo($uid, $newEmail, $me['display_name'], 'email_change');
            if ($sendErr) flash('error', $sendErr);
            redirect('account/email.php');
        }
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = $hasEmail ? 'อีเมล' : 'เพิ่มอีเมล';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
$setTitle = 'อีเมล';
$setLead = 'ใช้เข้าสู่ระบบ กู้รหัสผ่าน และรับการแจ้งเตือน';
require APP_ROOT . '/src/views/settings_head.php';
?>
<section class="card set-status">
  <span class="set-ico <?= $hasEmail ? 'is-ok' : 'is-warn' ?>" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18v12H3zM3 7l9 6 9-6"/></svg></span>
  <div class="set-status-main">
    <span class="muted small"><?= $hasEmail ? 'อีเมลปัจจุบัน' : 'ยังไม่มีอีเมล' ?></span>
    <strong><?= e($hasEmail ? $me['email'] : 'ชื่อผู้ใช้ ' . Auth::loginName($me['email'])) ?></strong>
  </div>
  <?php if ($hasEmail): ?>
    <span class="set-pill <?= $me['email_verified_at'] ? 'is-ok' : 'is-warn' ?>"><?= $me['email_verified_at'] ? '✓ ยืนยันแล้ว ' . e(thai_date($me['email_verified_at'])) : 'ยังไม่ยืนยัน' ?></span>
  <?php else: ?>
    <span class="set-pill is-warn">กู้รหัสผ่าน/รับแจ้งเตือนไม่ได้</span>
  <?php endif; ?>
</section>
<div class="set-grid">
  <section class="card set-card">
    <h2 class="set-card-title"><?= $hasEmail ? 'เปลี่ยนอีเมล' : 'เพิ่มอีเมล' ?></h2>
    <ol class="reg-steps" aria-label="ขั้นตอน">
      <li class="<?= $pending ? 'is-done' : 'is-current' ?>"><span><?= $pending ? '✓' : '1' ?></span>อีเมลใหม่ + รหัสผ่าน</li>
      <li class="<?= $pending ? 'is-current' : '' ?>"><span>2</span>กรอกรหัสจากอีเมลใหม่</li>
    </ol>
    <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
    <?php if ($notice): ?><div class="alert alert-success"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($pending): $wait = TwoFactor::resendWait('email_change'); ?>
      <p>ส่งรหัส 6 หลักไปที่ <strong><?= e($pending['email']) ?></strong> แล้ว — อีเมลของบัญชีจะเปลี่ยนทันทีเมื่อกรอกรหัสถูก (รหัสใช้ได้ <?= intdiv(TwoFactor::CODE_TTL, 60) ?> นาที)</p>
      <?= TwoFactor::devNotice('email_change') ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="verify">
        <label class="field"><span>รหัส 6 หลัก</span>
          <input type="text" name="code" required autofocus inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" class="otp-input set-otp" placeholder="123456"><?= $err('code') ?></label>
        <div class="set-actions set-actions-start">
          <button class="btn btn-primary"><?= $hasEmail ? 'ยืนยันและเปลี่ยนอีเมล' : 'ยืนยันและเพิ่มอีเมล' ?></button>
          <button class="btn btn-sm btn-ghost" name="action" value="resend" formnovalidate<?= $wait ? ' disabled' : '' ?>>ส่งรหัสใหม่<?= $wait ? " ({$wait} วิ)" : '' ?></button>
          <button class="btn btn-sm btn-ghost set-push" name="action" value="cancel" formnovalidate>ใช้อีเมลอื่น</button>
        </div>
      </form>
    <?php else: ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
        <label class="field"><span><?= $hasEmail ? 'อีเมลใหม่' : 'อีเมล' ?></span>
          <input type="email" name="email" value="<?= e($newEmail) ?>" maxlength="191" required autocomplete="email" placeholder="you@example.com"><?= $err('email') ?></label>
        <label class="field"><span>รหัสผ่านปัจจุบัน <span class="muted small">(ยืนยันว่าเป็นคุณ)</span></span>
          <input type="password" name="password" required autocomplete="current-password"><?= $err('password') ?></label>
        <div class="set-actions set-actions-start"><button class="btn btn-primary">ส่งรหัสยืนยัน</button></div>
      </form>
    <?php endif; ?>
  </section>
  <aside class="set-aside">
    <h2>เกิดอะไรขึ้นเมื่อ<?= $hasEmail ? 'เปลี่ยน' : 'เพิ่ม' ?>อีเมล</h2>
    <ol class="set-numlist">
      <li>ครั้งต่อไปเข้าสู่ระบบด้วยอีเมลใหม่ ใช้รหัสผ่านเดิม</li>
      <?php if ($hasEmail): ?><li>ส่งอีเมลแจ้งไปที่อีเมลเดิม เผื่อไม่ได้เป็นคุณที่เปลี่ยน</li><?php endif; ?>
      <li>ใบเสร็จ การแจ้งเตือน และรหัสยืนยัน 2 ขั้น จะส่งไปที่อีเมลใหม่</li>
    </ol>
  </aside>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
