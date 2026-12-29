<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (Auth::user()) redirect('account/');

// ทุกคนสมัครเป็นผู้ใช้ทั่วไปก่อน — จะลงประกาศ/ลงขาย ค่อยกรอกข้อมูลยืนยันตัวตนทีหลัง
// ขั้นที่ 1 กรอกข้อมูล → ส่งรหัส 6 หลักไปที่อีเมล → ขั้นที่ 2 กรอกรหัส แล้วจึงสร้างบัญชี (บัญชีที่สร้างได้ยืนยันอีเมลแล้วเสมอ)
const REG_TTL = 1800;   // ต้องกรอกรหัสให้เสร็จภายใน 30 นาที

if (input('cancel') === '1') {
    unset($_SESSION['reg_pending'], $_SESSION['otp']['register']);
    redirect(url('register.php'));
}

$pending = $_SESSION['reg_pending'] ?? null;
if (is_array($pending) && time() - (int) $pending['at'] > REG_TTL) {
    unset($_SESSION['reg_pending'], $_SESSION['otp']['register']);
    $pending = null;
    if (input('step') === 'code') flash('error', 'หมดเวลากรอกรหัส กรุณาสมัครใหม่อีกครั้ง');
}
$step = is_array($pending) && input('step') === 'code' ? 'code' : 'form';
if (input('step') === 'code' && !$pending) redirect(url('register.php'));

$errors = [];
$old = ['display_name' => '', 'email' => '', 'phone' => ''];
$next = input('next');
$error = $_SESSION['reg_send_error'] ?? null;
unset($_SESSION['reg_send_error']);
$notice = null;
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

if (is_post()) {
    verify_csrf();
    $action = input('action');

    if ($step === 'code' && $action === 'resend') {
        $error = TwoFactor::sendCodeTo(0, $pending['email'], $pending['name'], 'register');
        if (!$error) $notice = 'ส่งรหัสใหม่แล้ว รหัสเดิมใช้ไม่ได้อีก';
    } elseif ($step === 'code') {
        $key = 'reg#' . $pending['email'];
        if ($mins = Auth::loginLockedMinutes($key, $ip)) {
            $error = "กรอกรหัสผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
        } elseif (!TwoFactor::checkCode(0, 'register', input('code'))) {
            Auth::recordLoginFailure($key, $ip);
            $error = 'รหัสไม่ถูกต้องหรือหมดอายุแล้ว — ตรวจรหัสในอีเมลล่าสุด หรือกด "ส่งรหัสใหม่"';
        } else {
            Auth::clearLoginFailures($key);
            unset($_SESSION['reg_pending']);
            if (Auth::emailExists($pending['email'])) {   // มีคนสมัครอีเมลนี้ไปก่อนระหว่างรอรหัส
                flash('error', 'อีเมลนี้มีผู้ใช้แล้ว — เข้าสู่ระบบ หรือใช้ "ลืมรหัสผ่าน"');
                redirect(url('login.php'));
            }
            $id = Auth::registerHashed($pending['email'], $pending['hash'], $pending['name'], 'buyer', true);
            Database::pdo()->prepare('UPDATE users SET terms_accepted_at = NOW() WHERE id = ?')->execute([$id]);
            if (!empty($pending['phone_login']) && !Auth::phoneTaken($pending['phone_login'])) {   // เบอร์ไว้ใช้เข้าสู่ระบบแทนอีเมล
                Database::pdo()->prepare('UPDATE users SET phone = ?, phone_login = ? WHERE id = ?')->execute([$pending['phone'], $pending['phone_login'], $id]);
            }
            Notify::welcome($id);
            // สมัครเสร็จ → ไปหน้าเข้าสู่ระบบ (กรอกอีเมลไว้ให้) แล้วค่อยพาไปหน้าที่ตั้งใจไว้
            $_SESSION['login_prefill'] = $pending['email'];
            $after = $pending['type'] === 'accountant' ? url('account/provider.php') : safe_next((string) $pending['next'], 'account/');
            flash('success', 'ยืนยันอีเมลและสมัครสมาชิกเรียบร้อย กรุณาเข้าสู่ระบบด้วยอีเมลและรหัสผ่านที่ตั้งไว้');
            redirect(url('login.php') . '?next=' . rawurlencode($after));
        }
    } else {
        $old = ['display_name' => input('display_name'), 'email' => mb_strtolower(input('email')), 'phone' => trim(input('phone'))];
        $phoneNorm = $old['phone'] === '' ? null : Auth::normalizePhone($old['phone']);
        $password = (string) ($_POST['password'] ?? '');
        if ($old['display_name'] === '' || mb_strlen($old['display_name']) > 150) $errors['display_name'] = 'กรุณากรอกชื่อ';
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 191 || !Auth::hasEmail($old['email'])) $errors['email'] = 'อีเมลไม่ถูกต้อง';
        elseif (Auth::emailExists($old['email'])) $errors['email'] = 'อีเมลนี้มีผู้ใช้แล้ว';
        if ($old['phone'] !== '' && !$phoneNorm) $errors['phone'] = 'เบอร์โทรไม่ถูกต้อง (เช่น 081 234 5678)';
        elseif ($phoneNorm && Auth::phoneTaken($phoneNorm)) $errors['phone'] = 'เบอร์นี้มีผู้ใช้แล้ว';
        if (strlen($password) < 8) $errors['password'] = 'รหัสผ่านอย่างน้อย 8 ตัวอักษร';
        elseif ($password !== ($_POST['password_confirm'] ?? '')) $errors['password_confirm'] = 'รหัสผ่านไม่ตรงกัน';
        if (empty($_POST['accept'])) $errors['accept'] = 'กรุณายอมรับเงื่อนไขการใช้งาน';

        if (!$errors) {
            session_regenerate_id(true);
            unset($_SESSION['otp']['register']);   // อีเมลใหม่ = เริ่มนับเวลาขอรหัสใหม่
            $_SESSION['reg_pending'] = [
                'email' => $old['email'], 'name' => $old['display_name'], 'phone' => $old['phone'], 'phone_login' => $phoneNorm, 'hash' => password_hash($password, PASSWORD_DEFAULT),
                'type'  => input('type') === 'accountant' ? 'accountant' : '', 'next' => $next, 'at' => time(),
            ];
            $_SESSION['reg_send_error'] = TwoFactor::sendCodeTo(0, $old['email'], $old['display_name'], 'register');
            redirect(url('register.php') . '?step=code');
        }
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = $step === 'code' ? 'ยืนยันอีเมล' : 'สมัครสมาชิก';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container narrow">
  <div class="card auth-card">
    <ol class="reg-steps" aria-label="ขั้นตอนการสมัคร">
      <li class="<?= $step === 'form' ? 'is-current' : 'is-done' ?>"><span>1</span>กรอกข้อมูล</li>
      <li class="<?= $step === 'code' ? 'is-current' : '' ?>"><span>2</span>ยืนยันอีเมล</li>
    </ol>
<?php if ($step === 'code'): $wait = TwoFactor::resendWait('register'); ?>
    <a class="pill-link is-back auth-back" href="<?= e(url('register.php')) ?>?cancel=1">อีเมลผิด? แก้ไขข้อมูล</a>
    <h1>กรอกรหัสจากอีเมล</h1>
    <p class="muted">เราส่งรหัส 6 หลักไปที่ <strong><?= e($pending['email']) ?></strong> แล้ว รหัสใช้ได้ <?= intdiv(TwoFactor::CODE_TTL, 60) ?> นาที — บัญชีจะถูกสร้างเมื่อกรอกรหัสถูกต้อง</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($notice): ?><div class="alert alert-success"><?= e($notice) ?></div><?php endif; ?>
    <?= TwoFactor::devNotice('register') ?>
    <form method="post" action="<?= e(url('register.php')) ?>?step=code" data-no-ajax>
      <?= csrf_field() ?>
      <label class="field">
        <span>รหัส 6 หลัก</span>
        <input type="text" name="code" required autofocus inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
               autocomplete="one-time-code" class="otp-input" placeholder="123456">
      </label>
      <button class="btn btn-primary btn-block">ยืนยันและสร้างบัญชี</button>
    </form>
    <form method="post" action="<?= e(url('register.php')) ?>?step=code" class="center otp-resend" data-no-ajax>
      <?= csrf_field() ?>
      <span class="muted small">ไม่ได้รับอีเมล? ดูในโฟลเดอร์ Junk / สแปม หรือ</span>
      <button class="btn btn-sm btn-ghost" name="action" value="resend"<?= $wait ? ' disabled title="รอ ' . $wait . ' วินาที"' : '' ?>>ส่งรหัสใหม่<?= $wait ? " (รอ {$wait} วินาที)" : '' ?></button>
    </form>
<?php else: ?>
    <h1>สมัครสมาชิก</h1>
    <p class="muted small">สมัครฟรี ใช้หานักบัญชี ซื้อไฟล์ และคำนวณภาษีได้ทันที — ถ้าต้องการลงโปรไฟล์รับงานหรือลงขายไฟล์ ค่อยกรอกข้อมูลยืนยันตัวตนภายหลัง</p>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="type" value="<?= input('type') === 'accountant' ? 'accountant' : '' ?>">
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <label class="field"><span>ชื่อที่แสดง</span>
        <input type="text" name="display_name" value="<?= e($old['display_name']) ?>" maxlength="150" required autocomplete="name"><?= $err('display_name') ?></label>
      <label class="field"><span>อีเมล</span>
        <input type="email" name="email" value="<?= e($old['email']) ?>" required autocomplete="email" placeholder="you@example.com">
        <small>เราจะส่งรหัส 6 หลักไปที่อีเมลนี้เพื่อยืนยันก่อนเริ่มใช้งาน</small><?= $err('email') ?></label>
      <label class="field"><span>เบอร์โทร <span class="muted small">(ไม่บังคับ)</span></span>
        <input type="tel" name="phone" value="<?= e($old['phone']) ?>" maxlength="20" autocomplete="tel" inputmode="tel" placeholder="081 234 5678">
        <small>ใส่แล้วเข้าสู่ระบบด้วยเบอร์แทนอีเมลได้</small><?= $err('phone') ?></label>
      <label class="field"><span>รหัสผ่าน</span>
        <input type="password" name="password" minlength="8" required autocomplete="new-password"><?= $err('password') ?></label>
      <label class="field"><span>ยืนยันรหัสผ่าน</span>
        <input type="password" name="password_confirm" required autocomplete="new-password"><?= $err('password_confirm') ?></label>
      <label class="check">
        <input type="checkbox" name="accept" value="1" <?= !empty($_POST['accept']) ? 'checked' : '' ?>>
        <span>ยอมรับ<a href="<?= e(url('terms.php')) ?>" target="_blank">เงื่อนไขการใช้งาน</a>และ<a href="<?= e(url('privacy.php')) ?>" target="_blank">นโยบายความเป็นส่วนตัว</a></span>
      </label>
      <?= $err('accept') ?>
      <button class="btn btn-primary btn-block">รับรหัสยืนยันทางอีเมล</button>
    </form>
    <div class="auth-alt"><span>มีบัญชีแล้ว?</span><a class="btn btn-outline btn-block" href="<?= e(url('login.php')) ?>">เข้าสู่ระบบ</a></div>
<?php endif; ?>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
