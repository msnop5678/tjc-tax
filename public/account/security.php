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
    if ($action === 'forget' || $action === 'forget_all') {
        // นำเครื่องที่จดจำไว้ออก → ครั้งหน้าเครื่องนั้นต้องกรอกรหัสจากอีเมลอีกครั้ง
        if ($action === 'forget') TwoFactor::forget($uid, (int) input('id')); else TwoFactor::forgetAll($uid);
        flash('success', $action === 'forget' ? 'นำเครื่องออกแล้ว ครั้งหน้าเครื่องนั้นต้องกรอกรหัสจากอีเมล' : 'นำเครื่องที่จดจำไว้ออกทั้งหมดแล้ว');
        redirect($back);
    } elseif ($action === 'send' && !$required && $hasEmail) {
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
            TwoFactor::trustDevice($uid);   // เพิ่งกรอกรหัสจากเครื่องนี้ → จดจำไว้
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
$sendBtn = fn(string $label, string $cls = 'btn btn-ghost') => '<button class="' . $cls . '" name="action" value="send" form="otp-send"' . ($wait ? ' disabled' : '') . '>' . e($label) . ($wait ? " ({$wait} วิ)" : '') . '</button>';

$pageTitle = 'ยืนยันตัวตน 2 ขั้น';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
$setTitle = 'ยืนยันตัวตน 2 ขั้น';
$setLead = 'เข้าสู่ระบบจากเครื่องใหม่ต้องกรอกรหัส 6 หลักจากอีเมลด้วย — รหัสผ่านรั่วก็ยังเข้าบัญชีไม่ได้ เครื่องที่กรอกรหัสแล้วจดจำไว้ ' . TwoFactor::TRUST_DAYS . ' วัน';
require APP_ROOT . '/src/views/settings_head.php';
$masked = $hasEmail ? TwoFactor::maskEmail($me['email']) : '';
$shield = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>';
?>
<?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="alert alert-success"><?= e($notice) ?></div><?php endif; ?>

<section class="card set-card set-2fa">
  <?php if ($required): ?>
    <div class="set-status-row">
      <span class="set-ico is-ok" aria-hidden="true"><?= $shield ?><path d="M9 12l2 2 4-4"/></svg></span>
      <div class="set-status-main"><strong>เปิดอยู่เสมอ</strong><span class="muted small">บัญชีทีมงาน/แอดมินปิดไม่ได้ — รหัสส่งไปที่ <?= e($masked ?: '-') ?></span></div>
    </div>
    <?php if (!$hasEmail): ?><div class="alert alert-error alert-act"><span>บัญชีนี้ยังไม่มีอีเมล จะเข้าสู่ระบบครั้งหน้าไม่ได้</span><a class="btn btn-sm btn-outline" href="<?= e(url('account/email.php')) ?>">เพิ่มอีเมลตอนนี้</a></div><?php endif; ?>

  <?php elseif (!$hasEmail): ?>
    <div class="set-status-row">
      <span class="set-ico is-warn" aria-hidden="true"><?= $shield ?></svg></span>
      <div class="set-status-main"><strong>ต้องมีอีเมลก่อน</strong><span class="muted small">บัญชีนี้สมัครด้วยชื่อผู้ใช้ จึงยังไม่มีอีเมลให้ส่งรหัส</span></div>
      <a class="btn btn-primary" href="<?= e(url('account/email.php')) ?>">เพิ่มอีเมล</a>
    </div>

  <?php elseif ($enabled): ?>
    <div class="set-status-row">
      <span class="set-ico is-ok" aria-hidden="true"><?= $shield ?><path d="M9 12l2 2 4-4"/></svg></span>
      <div class="set-status-main"><strong>เปิดอยู่</strong><span class="muted small">ตั้งแต่ <?= e(thai_date($me['totp_enabled_at'])) ?> · รหัสส่งไปที่ <?= e($masked) ?></span></div>
      <a class="btn btn-sm btn-ghost" href="<?= e(url('account/email.php')) ?>">เปลี่ยนอีเมล</a>
    </div>
    <details class="set-danger"<?= $errors || $sent ? ' open' : '' ?>>
      <summary>ปิดยืนยันตัวตน 2 ขั้น</summary>
      <p class="small muted">ต้องใช้รหัสผ่าน และรหัส 6 หลักที่ส่งไปที่ <?= e($masked) ?></p>
      <?= TwoFactor::devNotice('disable') ?>
      <form method="post" novalidate data-ajax>
        <?= csrf_field() ?>
        <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
        <div class="set-inline">
          <label class="field"><span>รหัสผ่าน</span><input type="password" name="password" autocomplete="current-password"><?= $err('password') ?></label>
          <label class="field"><span>รหัส 6 หลักจากอีเมล</span>
            <span class="otp-row"><input type="text" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="otp-input" placeholder="123456"><?= $sendBtn($sent ? 'ส่งรหัสใหม่' : 'ส่งรหัส') ?></span><?= $err('code') ?></label>
        </div>
        <button class="btn btn-danger" name="action" value="disable" data-confirm="ปิดยืนยันตัวตน 2 ขั้น? บัญชีจะเหลือแค่รหัสผ่านป้องกัน" data-confirm-title="ปิดยืนยันตัวตน 2 ขั้น" data-confirm-ok="ปิด">ปิดยืนยันตัวตน 2 ขั้น</button>
      </form>
    </details>

  <?php else: ?>
    <div class="set-status-row">
      <span class="set-ico is-warn" aria-hidden="true"><?= $shield ?></svg></span>
      <div class="set-status-main"><strong>ปิดอยู่</strong><span class="muted small">รหัสจะส่งไปที่ <?= e($masked) ?></span></div>
      <?php if (!$sent): ?><?= $sendBtn('เปิดใช้งาน', 'btn btn-primary') ?><?php endif; ?>
    </div>
    <?php if ($sent): ?>
      <div class="set-otp-step">
        <p class="small">ส่งรหัสไปที่ <strong><?= e($masked) ?></strong> แล้ว กรอกรหัสเพื่อเปิดใช้งาน (รหัสใช้ได้ <?= intdiv(TwoFactor::CODE_TTL, 60) ?> นาที ไม่ได้รับดูในโฟลเดอร์ Junk / สแปม)</p>
        <?= TwoFactor::devNotice('enable') ?>
        <form method="post" novalidate class="set-inline-form" data-ajax>
          <?= csrf_field() ?>
          <label class="sr-only" for="otp-enable">รหัส 6 หลัก</label>
          <input type="text" id="otp-enable" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="otp-input" placeholder="123456" autofocus>
          <button class="btn btn-primary" name="action" value="enable">ยืนยันรหัส</button>
          <?= $sendBtn('ส่งรหัสใหม่', 'btn btn-sm btn-ghost') ?>
        </form>
        <?= $err('code') ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<?php if ($required || $enabled): $devices = TwoFactor::devices($uid); $curSel = TwoFactor::currentSelector(); ?>
  <section class="card set-card trusted-devices">
    <div class="set-card-head">
      <h2 class="set-card-title">เครื่องที่จดจำไว้</h2>
      <?php if (count($devices) > 1): ?>
        <form method="post" data-ajax><?= csrf_field() ?><button class="btn btn-sm btn-ghost set-danger-link" name="action" value="forget_all" data-confirm="ลืมเครื่องที่จดจำไว้ทั้งหมด? ทุกเครื่องรวมเครื่องนี้ต้องกรอกรหัสจากอีเมลครั้งหน้า" data-confirm-title="ลืมทุกเครื่อง" data-confirm-ok="ลืมทุกเครื่อง">ลืมทุกเครื่อง</button></form>
      <?php endif; ?>
    </div>
    <?php if (!$devices): ?><p class="ov-empty">ยังไม่มีเครื่องที่จดจำไว้</p><?php endif; ?>
    <?php foreach ($devices as $dv): $isCur = $dv['selector'] === $curSel; $isPhone = (bool) preg_match('/iPhone|Android|มือถือ/u', (string) $dv['label']); ?>
      <div class="device-row">
        <span class="device-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><?= $isPhone ? '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>' : '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>' ?></svg></span>
        <span class="device-main"><strong><?= e($dv['label']) ?><?= $isCur ? ' <span class="set-pill is-gold">เครื่องนี้</span>' : '' ?></strong>
          <span>ใช้ล่าสุด <?= e(thai_date($dv['last_used_at'])) ?> · หมดอายุ <?= e(thai_date($dv['expires_at'])) ?></span></span>
        <form method="post" data-ajax><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $dv['id'] ?>">
          <button class="btn btn-ghost btn-sm" name="action" value="forget" data-confirm="ลืม <?= e($dv['label']) ?>? ครั้งหน้าเครื่องนั้นต้องกรอกรหัสจากอีเมล" data-confirm-title="ลืมเครื่องนี้" data-confirm-ok="ลืมเครื่อง">ลืมเครื่องนี้</button></form>
      </div>
    <?php endforeach; ?>
    <p class="muted small">จำเครื่องละ <?= TwoFactor::TRUST_DAYS ?> วัน · เปลี่ยนรหัสผ่านแล้วลืมเครื่องอื่นอัตโนมัติ</p>
  </section>
<?php endif; ?>
<?php /* ปุ่มส่งรหัสอยู่ในฟอร์มแยก: กด Enter ในช่องรหัสจะไม่ไปกดปุ่มส่งรหัส */ ?>
<form method="post" id="otp-send" hidden data-ajax><?= csrf_field() ?></form>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>