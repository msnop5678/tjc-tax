<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ตั้งชื่อที่แสดง — หลังสมัครด้วยชื่อผู้ใช้จะถูกพามาที่นี่ก่อน (แก้ภายหลังได้จากเมนูตั้งค่าบัญชี)
$me = Auth::requireLogin();
$welcome = input('welcome') === '1';
$next = input('next');
// ครั้งแรกหลังสมัคร: ชื่อยังเป็นชื่อผู้ใช้อยู่ → เว้นว่างให้พิมพ์ใหม่
$name = $welcome && $me['display_name'] === Auth::loginName($me['email']) ? '' : $me['display_name'];
$error = null;

if (is_post()) {
    verify_csrf();
    $name = trim(preg_replace('/\s+/u', ' ', input('display_name')));
    if ($name === '') $error = 'กรุณากรอกชื่อที่แสดง';
    elseif (mb_strlen($name) > 150) $error = 'ชื่อยาวเกิน 150 ตัวอักษร';
    else {
        Database::pdo()->prepare('UPDATE users SET display_name = ? WHERE id = ?')->execute([$name, (int) $me['id']]);
        flash('success', $welcome ? "ยินดีต้อนรับ $name" : 'บันทึกชื่อที่แสดงแล้ว');
        redirect(safe_next($next, $welcome ? 'account/' : 'account/name.php'));
    }
}

$pageTitle = $welcome ? 'ตั้งชื่อของคุณ' : 'ชื่อที่แสดง';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1><?= $welcome ? 'สมัครสมาชิกเรียบร้อย — ตั้งชื่อของคุณ' : 'ชื่อที่แสดง' ?></h1>
  <p>ชื่อนี้จะแสดงบนหัวเว็บ ในรีวิว และในคำสั่งซื้อ เปลี่ยนได้ตลอด<?= Auth::hasEmail($me['email']) ? '' : ' — ใช้เข้าสู่ระบบด้วยชื่อผู้ใช้ <strong>' . e(Auth::loginName($me['email'])) . '</strong> เหมือนเดิม' ?></p>
</div></section>
<div class="container narrow">
  <form method="post" class="card name-form" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <input type="hidden" name="welcome" value="<?= $welcome ? '1' : '' ?>">
    <label class="field"><span>ชื่อที่แสดง</span>
      <input type="text" name="display_name" value="<?= e($name) ?>" maxlength="150" required autocomplete="name" placeholder="เช่น สมชาย ใจดี" <?= $welcome ? 'autofocus' : '' ?>>
      <?php if ($error): ?><em class="error"><?= e($error) ?></em><?php endif; ?></label>
    <div class="form-actions">
      <?php if ($welcome): ?><a class="btn btn-ghost" href="<?= e(safe_next($next, 'account/')) ?>">ข้ามไปก่อน</a><?php else: ?><span></span><?php endif; ?>
      <button class="btn btn-primary"><?= $welcome ? 'บันทึก และไปต่อ →' : 'บันทึก' ?></button>
    </div>
  </form>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
