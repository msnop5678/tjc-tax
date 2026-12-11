<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$uid = (int) $me['id'];
$errors = [];
const PW_MAX_FAILS = 5;          // ใส่รหัสผ่านเดิมผิดได้กี่ครั้ง
const PW_LOCK_SECONDS = 900;     // ต่อ 15 นาที

if (is_post()) {
    verify_csrf();
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['new_password_confirm'] ?? '');
    $fails = array_filter($_SESSION['pw_fails'] ?? [], fn($t) => $t > time() - PW_LOCK_SECONDS);

    if (count($fails) >= PW_MAX_FAILS) {
        $errors['form'] = 'ใส่รหัสผ่านปัจจุบันผิดหลายครั้ง กรุณารอ 15 นาทีแล้วลองใหม่ หรือใช้ "ลืมรหัสผ่าน" หลังออกจากระบบ';
    } else {
        if ($current === '') $errors['current_password'] = 'กรุณากรอกรหัสผ่านปัจจุบัน';
        elseif (!Auth::verifyPassword($uid, $current)) {
            $errors['current_password'] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
            $fails[] = time();
        }
        if (strlen($new) < 8) $errors['new_password'] = 'รหัสผ่านใหม่อย่างน้อย 8 ตัวอักษร';
        elseif (strlen($new) > 200) $errors['new_password'] = 'รหัสผ่านยาวเกินไป';
        elseif (!isset($errors['current_password']) && hash_equals($current, $new)) $errors['new_password'] = 'รหัสผ่านใหม่ต้องไม่ซ้ำกับรหัสผ่านเดิม';
        if (!isset($errors['new_password']) && $new !== $confirm) $errors['new_password_confirm'] = 'รหัสผ่านใหม่ไม่ตรงกัน';
    }
    $_SESSION['pw_fails'] = array_values($fails);

    if (!$errors) {
        Auth::setPassword($uid, $new);
        Auth::login($uid);            // session นี้อยู่ต่อ อุปกรณ์อื่นถูกออกจากระบบ
        unset($_SESSION['pw_fails']);
        Notify::passwordChanged($uid, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        flash('success', 'เปลี่ยนรหัสผ่านเรียบร้อย และออกจากระบบในอุปกรณ์อื่นแล้ว');
        redirect('account/');
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = 'เปลี่ยนรหัสผ่าน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero">
  <div class="container">
    <h1>เปลี่ยนรหัสผ่าน</h1>
    <p>เพื่อความปลอดภัย เมื่อเปลี่ยนรหัสผ่านแล้ว ระบบจะออกจากระบบในอุปกรณ์อื่นทั้งหมด และส่งอีเมลแจ้งให้คุณทราบ</p>
  </div>
</section>
<div class="container narrow-lg pw-layout">
  <form method="post" class="card pw-card" novalidate>
    <?= csrf_field() ?>
    <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
    <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
    <label class="field"><span>รหัสผ่านปัจจุบัน</span>
      <span class="pw-input"><input type="password" name="current_password" required autocomplete="current-password"><button type="button" class="pw-toggle" aria-label="แสดงรหัสผ่าน">แสดง</button></span>
      <?= $err('current_password') ?></label>
    <label class="field"><span>รหัสผ่านใหม่</span>
      <span class="pw-input"><input type="password" name="new_password" id="new_password" minlength="8" required autocomplete="new-password"><button type="button" class="pw-toggle" aria-label="แสดงรหัสผ่าน">แสดง</button></span>
      <span class="pw-meter" aria-hidden="true"><span id="pw-meter-bar"></span></span>
      <small id="pw-meter-text">อย่างน้อย 8 ตัวอักษร ผสมตัวพิมพ์ใหญ่ ตัวเลข หรือสัญลักษณ์จะปลอดภัยขึ้น</small>
      <?= $err('new_password') ?></label>
    <label class="field"><span>ยืนยันรหัสผ่านใหม่</span>
      <span class="pw-input"><input type="password" name="new_password_confirm" required autocomplete="new-password"><button type="button" class="pw-toggle" aria-label="แสดงรหัสผ่าน">แสดง</button></span>
      <?= $err('new_password_confirm') ?></label>
    <div class="pw-actions">
      <button class="btn btn-primary btn-lg">บันทึกรหัสผ่านใหม่</button>
      <a class="btn btn-ghost" href="<?= e(url('account/')) ?>">ยกเลิก</a>
    </div>
  </form>
  <aside class="pw-tips">
    <h2 class="card-title">รหัสผ่านที่ดี</h2>
    <ul>
      <li>ยาวอย่างน้อย 12 ตัวอักษร ยิ่งยาวยิ่งปลอดภัย</li>
      <li>ไม่ใช้ซ้ำกับเว็บไซต์อื่น โดยเฉพาะอีเมลและธนาคาร</li>
      <li>หลีกเลี่ยงวันเกิด ชื่อ เบอร์โทร หรือคำที่เดาง่าย</li>
      <li>ใช้โปรแกรมจัดการรหัสผ่านช่วยจำ</li>
    </ul>
  </aside>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
