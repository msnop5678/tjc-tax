<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (Auth::user()) redirect('account/');

// ทุกคนสมัครเป็นผู้ใช้ทั่วไปก่อน — จะลงประกาศ/ลงขาย ค่อยกรอกข้อมูลยืนยันตัวตนทีหลัง
// config auth.register_with_email = false → สมัครด้วยชื่อผู้ใช้ ไม่ต้องมีอีเมล
$withEmail = !empty($GLOBALS['config']['auth']['register_with_email']);
$errors = [];
$old = ['display_name' => '', 'email' => '', 'username' => ''];
$next = input('next');

if (is_post()) {
    verify_csrf();
    $old = [
        'display_name' => input('display_name'),
        'email'        => mb_strtolower(input('email')),
        'username'     => mb_strtolower(input('username')),
    ];
    // ถ้าส่งอีเมลมา (หรือเปิดโหมดอีเมล) ใช้แบบอีเมล ไม่งั้นใช้ชื่อผู้ใช้
    $useEmail = $withEmail || $old['email'] !== '';
    $password = (string) ($_POST['password'] ?? '');

    if ($useEmail) {
        if ($old['display_name'] === '' || mb_strlen($old['display_name']) > 150) $errors['display_name'] = 'กรุณากรอกชื่อ';
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 191 || !Auth::hasEmail($old['email'])) $errors['email'] = 'อีเมลไม่ถูกต้อง';
        elseif (Auth::emailExists($old['email'])) $errors['email'] = 'อีเมลนี้มีผู้ใช้แล้ว';
        $login = $old['email'];
        $name = $old['display_name'];
    } else {
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,29}$/', $old['username'])) $errors['username'] = 'ชื่อผู้ใช้ 3–30 ตัว ใช้ a-z 0-9 . _ - (ขึ้นต้นด้วยตัวอักษรหรือตัวเลข)';
        elseif (Auth::emailExists(Auth::loginToEmail($old['username']))) $errors['username'] = 'ชื่อผู้ใช้นี้มีคนใช้แล้ว';
        $login = Auth::loginToEmail($old['username']);
        $name = $old['display_name'] !== '' ? str_limit($old['display_name'], 150) : $old['username'];
    }
    if (strlen($password) < 8) $errors['password'] = 'รหัสผ่านอย่างน้อย 8 ตัวอักษร';
    elseif ($password !== ($_POST['password_confirm'] ?? '')) $errors['password_confirm'] = 'รหัสผ่านไม่ตรงกัน';
    if (empty($_POST['accept'])) $errors['accept'] = 'กรุณายอมรับเงื่อนไขการใช้งาน';

    if (!$errors) {
        $id = Auth::register($login, $password, $name, 'buyer');
        Database::pdo()->prepare('UPDATE users SET terms_accepted_at = NOW() WHERE id = ?')->execute([$id]);
        Auth::login($id);
        Notify::welcome($id);
        if ($useEmail) EmailVerification::send($id);
        if (!$useEmail) {   // สมัครด้วยชื่อผู้ใช้ → ขั้นต่อไปตั้งชื่อที่แสดง แล้วค่อยไปหน้าที่ตั้งใจไว้
            $target = input('type') === 'accountant' ? url('account/provider.php') : safe_next($next, 'account/');
            flash('success', 'สมัครสมาชิกเรียบร้อย');
            redirect(url('account/name.php') . '?welcome=1&next=' . rawurlencode($target));
        }
        if (input('type') === 'accountant') {
            flash('success', 'สมัครสมาชิกเรียบร้อย ขั้นต่อไป: กรอกข้อมูลยืนยันตัวตน แล้วลงโปรไฟล์หรือลงขายไฟล์ได้เลย');
            redirect('account/provider.php');
        }
        flash('success', 'สมัครสมาชิกเรียบร้อย');
        redirect(safe_next($next, 'account/'));
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = 'สมัครสมาชิก';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container narrow">
  <div class="card auth-card">
    <h1>สมัครสมาชิก</h1>
    <p class="muted small">สมัครฟรี ใช้หานักบัญชี ซื้อไฟล์ และคำนวณภาษีได้ทันที — ถ้าต้องการลงโปรไฟล์รับงานหรือลงขายไฟล์ ค่อยกรอกข้อมูลยืนยันตัวตนภายหลัง</p>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="type" value="<?= input('type') === 'accountant' ? 'accountant' : '' ?>">
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <?php if ($withEmail): ?>
        <label class="field"><span>ชื่อที่แสดง</span>
          <input type="text" name="display_name" value="<?= e($old['display_name']) ?>" maxlength="150" required><?= $err('display_name') ?></label>
        <label class="field"><span>อีเมล</span>
          <input type="email" name="email" value="<?= e($old['email']) ?>" required autocomplete="email"><?= $err('email') ?></label>
      <?php else: ?>
        <label class="field"><span>ชื่อผู้ใช้</span>
          <input type="text" name="username" value="<?= e($old['username']) ?>" maxlength="30" required autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="เช่น somchai">
          <small>ใช้เข้าสู่ระบบ — a-z 0-9 . _ - อย่างน้อย 3 ตัว</small><?= $err('username') ?></label>
      <?php endif; ?>
      <label class="field"><span>รหัสผ่าน</span>
        <input type="password" name="password" minlength="8" required autocomplete="new-password"><?= $err('password') ?></label>
      <label class="field"><span>ยืนยันรหัสผ่าน</span>
        <input type="password" name="password_confirm" required autocomplete="new-password"><?= $err('password_confirm') ?></label>
      <label class="check">
        <input type="checkbox" name="accept" value="1" <?= !empty($_POST['accept']) ? 'checked' : '' ?>>
        <span>ยอมรับ<a href="<?= e(url('terms.php')) ?>" target="_blank">เงื่อนไขการใช้งาน</a>และ<a href="<?= e(url('privacy.php')) ?>" target="_blank">นโยบายความเป็นส่วนตัว</a></span>
      </label>
      <?= $err('accept') ?>
      <button class="btn btn-primary btn-block">สมัครสมาชิก</button>
    </form>
    <p class="muted small center">มีบัญชีแล้ว? <a href="<?= e(url('login.php')) ?>">เข้าสู่ระบบ</a></p>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
