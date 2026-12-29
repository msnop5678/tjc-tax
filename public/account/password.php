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
        $keepDevice = TwoFactor::isTrusted($uid);   // เครื่องนี้จดจำไว้อยู่ → จำต่อ (setPassword ลืมทุกเครื่อง)
        Auth::setPassword($uid, $new);
        if ($keepDevice) TwoFactor::trustDevice($uid);
        Auth::login($uid);            // session นี้อยู่ต่อ อุปกรณ์อื่นถูกออกจากระบบ
        unset($_SESSION['pw_fails']);
        Notify::passwordChanged($uid, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        flash('success', 'เปลี่ยนรหัสผ่านเรียบร้อย — เครื่องอื่นถูกออกจากระบบแล้ว เครื่องนี้ใช้ต่อได้');
        redirect('account/password.php');
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';
$eye = '';   // ปุ่มรูปตาใส่ให้อัตโนมัติโดย site.js

$pageTitle = 'รหัสผ่าน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
$setTitle = 'รหัสผ่าน';
$pwSt = Database::pdo()->prepare('SELECT password_changed_at FROM users WHERE id = ?');
$pwSt->execute([$uid]);
$pwChanged = $pwSt->fetchColumn();
$setLead = ($pwChanged ? 'เปลี่ยนล่าสุด ' . e(thai_date((string) $pwChanged)) . ' — ' : '') . 'เปลี่ยนแล้วเครื่องอื่นจะถูกออกจากระบบ ส่วนเครื่องนี้ใช้ต่อได้เลย';
require APP_ROOT . '/src/views/settings_head.php';
?>
<form method="post" class="card set-card set-rows" novalidate>
  <?= csrf_field() ?>
  <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
  <div class="set-row">
    <div>
      <h2 class="set-card-title"><label for="current_password">รหัสผ่านปัจจุบัน</label></h2>
      <p class="small muted">ยืนยันว่าเป็นคุณก่อนเปลี่ยน</p>
    </div>
    <div>
      <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
      <div class="field">
        <input type="password" name="current_password" id="current_password" required autocomplete="current-password">
        <?= $err('current_password') ?></div>
      <a class="pill-link" href="<?= e(url('forgot-password.php')) ?>">ลืมรหัสผ่านปัจจุบัน?</a>
    </div>
  </div>
  <div class="set-row">
    <div>
      <h2 class="set-card-title">ตั้งรหัสผ่านใหม่</h2>
      <p class="small muted">ใช้ประโยคสั้น ๆ ที่จำง่าย เช่น “ภาษีปีนี้ยื่นทัน2569” ยิ่งยาวยิ่งปลอดภัย และไม่ใช้ซ้ำกับอีเมลหรือธนาคาร</p>
      <?php if (Auth::hasEmail($me['email'])): ?><p class="small muted">เปลี่ยนแล้วจะส่งอีเมลแจ้งไปที่ <?= e($me['email']) ?></p><?php endif; ?>
    </div>
    <div>
      <label class="field"><span>รหัสผ่านใหม่</span>
        <input type="password" name="new_password" id="new_password" minlength="8" required autocomplete="new-password">
        <span class="pw-meter" aria-hidden="true"><span id="pw-meter-bar"></span></span>
        <small id="pw-meter-text">อย่างน้อย 8 ตัวอักษร</small>
        <?= $err('new_password') ?></label>
      <ul class="pw-checks" id="pw-checks" aria-live="polite">
        <li data-rule="len8">อย่างน้อย 8 ตัว (บังคับ)</li>
        <li data-rule="digit">มีตัวเลข</li>
        <li data-rule="case">พิมพ์เล็กและใหญ่</li>
        <li data-rule="symbol">มีสัญลักษณ์</li>
        <li data-rule="len12">12 ตัวขึ้นไป (แนะนำ)</li>
      </ul>
      <label class="field"><span>ยืนยันรหัสผ่านใหม่</span>
        <input type="password" name="new_password_confirm" id="new_password_confirm" required autocomplete="new-password">
        <small id="pw-match" class="pw-match" aria-live="polite"></small>
        <?= $err('new_password_confirm') ?></label>
      <div class="set-actions">
        <button class="btn btn-primary">บันทึกรหัสผ่านใหม่</button>
        <a class="btn btn-ghost" href="<?= e(url('account/')) ?>">ยกเลิก</a>
      </div>
    </div>
  </div>
</form>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>