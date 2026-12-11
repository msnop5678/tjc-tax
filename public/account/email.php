<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// เปลี่ยนอีเมล / เพิ่มอีเมล (บัญชีที่สมัครด้วยชื่อผู้ใช้) — อีเมลจะเปลี่ยนหลังกดลิงก์ยืนยันในอีเมลใหม่
$me = Auth::requireLogin();
$uid = (int) $me['id'];
$hasEmail = Auth::hasEmail($me['email']);
$errors = [];
$newEmail = '';

if (is_post()) {
    verify_csrf();
    $newEmail = mb_strtolower(input('email'));
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if ($mins = Auth::loginLockedMinutes($me['email'], $ip)) {
        $errors['form'] = "ใส่รหัสผ่านผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
    } elseif (!Auth::verifyPassword($uid, (string) ($_POST['password'] ?? ''))) {
        $errors['password'] = 'รหัสผ่านไม่ถูกต้อง';
        Auth::recordLoginFailure($me['email'], $ip);
    } elseif ($msg = EmailVerification::requestChange($uid, $newEmail)) {
        $errors['email'] = $msg;
    }
    if (!$errors) {
        flash('success', "ส่งลิงก์ยืนยันไปที่ $newEmail แล้ว — อีเมลของบัญชีจะเปลี่ยนเมื่อคุณกดลิงก์ในอีเมลนั้น (ภายใน " . EmailVerification::TTL_HOURS . ' ชั่วโมง)');
        redirect('account/email.php');
    }
}
$st = Database::pdo()->prepare("SELECT email, created_at FROM email_verifications WHERE user_id = ? AND purpose = 'change' AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1");
$st->execute([$uid]);
$pending = $st->fetch() ?: null;
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = $hasEmail ? 'เปลี่ยนอีเมล' : 'เพิ่มอีเมล';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1><?= e($pageTitle) ?></h1>
  <?php if ($hasEmail): ?>
    <p>อีเมลปัจจุบัน <strong><?= e($me['email']) ?></strong> — ใช้เข้าสู่ระบบ กู้รหัสผ่าน และรับการแจ้งเตือน</p>
  <?php else: ?>
    <p>ตอนนี้คุณเข้าสู่ระบบด้วยชื่อผู้ใช้ <strong><?= e(Auth::loginName($me['email'])) ?></strong> และยังไม่มีอีเมล จึง<strong>กู้รหัสผ่านและรับการแจ้งเตือนไม่ได้</strong> เพิ่มอีเมลเพื่อแก้ปัญหานี้ หลังยืนยันแล้วจะเข้าสู่ระบบด้วยอีเมลแทนชื่อผู้ใช้</p>
  <?php endif; ?>
</div></section>
<div class="container narrow">
  <?php if ($pending): ?>
    <div class="alert alert-info">รอยืนยันอีเมลใหม่ <strong><?= e($pending['email']) ?></strong> — กดลิงก์ในอีเมลนั้นเพื่อเปลี่ยน (ขอใหม่ด้านล่างได้ถ้าไม่ได้รับ)</div>
  <?php endif; ?>
  <form method="post" class="card" novalidate>
    <?= csrf_field() ?>
    <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
    <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
    <label class="field"><span><?= $hasEmail ? 'อีเมลใหม่' : 'อีเมล' ?></span>
      <input type="email" name="email" value="<?= e($newEmail) ?>" maxlength="191" required autocomplete="email"><?= $err('email') ?></label>
    <label class="field"><span>รหัสผ่านปัจจุบัน (เพื่อยืนยันว่าเป็นคุณ)</span>
      <input type="password" name="password" required autocomplete="current-password"><?= $err('password') ?></label>
    <button class="btn btn-primary btn-block">ส่งลิงก์ยืนยัน</button>
  </form>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
