<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ตั้งค่าบัญชี › โปรไฟล์: รูปโปรไฟล์ ชื่อที่แสดง เบอร์โทร
$me = Auth::requireLogin();
$uid = (int) $me['id'];
$pdo = Database::pdo();
$errors = [];
$old = ['display_name' => $me['display_name'], 'phone' => (string) ($me['phone'] ?? '')];

if (is_post()) {
    verify_csrf();
    if (input('action') === 'remove_avatar') {
        if ($me['avatar_url']) Uploads::deleteImage((string) $me['avatar_url']);
        $pdo->prepare('UPDATE users SET avatar_url = NULL WHERE id = ?')->execute([$uid]);
        flash('success', 'ลบรูปโปรไฟล์แล้ว');
        redirect('account/name.php');
    }
    $old = ['display_name' => trim(preg_replace('/\s+/u', ' ', input('display_name'))), 'phone' => trim(input('phone'))];
    if ($old['display_name'] === '') $errors['display_name'] = 'กรุณากรอกชื่อที่แสดง';
    elseif (mb_strlen($old['display_name']) > 150) $errors['display_name'] = 'ชื่อยาวเกิน 150 ตัวอักษร';
    $phoneNorm = $old['phone'] === '' ? null : Auth::normalizePhone($old['phone']);
    if ($old['phone'] !== '' && !$phoneNorm) $errors['phone'] = 'เบอร์โทรไม่ถูกต้อง (เช่น 081 234 5678 หรือ +66 81 234 5678)';
    elseif ($phoneNorm && Auth::phoneTaken($phoneNorm, $uid)) $errors['phone'] = 'เบอร์นี้ใช้เข้าสู่ระบบกับบัญชีอื่นแล้ว';
    $newAvatar = null;
    if (!$errors && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        [$newAvatar, $avErr] = Uploads::storeAvatar($_FILES['avatar']);
        if ($avErr) $errors['avatar'] = $avErr;
    }
    if (!$errors) {
        $pdo->prepare('UPDATE users SET display_name = ?, phone = ?, phone_login = ?' . ($newAvatar ? ', avatar_url = ?' : '') . ' WHERE id = ?')
            ->execute(array_merge([$old['display_name'], $old['phone'] !== '' ? $old['phone'] : null, $phoneNorm], $newAvatar ? [$newAvatar] : [], [$uid]));
        if ($newAvatar && $me['avatar_url']) Uploads::deleteImage((string) $me['avatar_url']);
        flash('success', 'บันทึกโปรไฟล์แล้ว');
        redirect('account/name.php');
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';
$hasEmail = Auth::hasEmail($me['email']);
$preview = ['display_name' => $old['display_name'] ?: $me['display_name'], 'avatar_url' => $me['avatar_url']];

$pageTitle = 'โปรไฟล์';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
$setTitle = 'โปรไฟล์';
$setLead = 'รูปและชื่อที่คนอื่นเห็นบนเว็บ — เปลี่ยนได้ตลอด';
require APP_ROOT . '/src/views/settings_head.php';
?>
<div class="set-grid">
  <form method="post" enctype="multipart/form-data" class="card set-card" novalidate id="profile-form">
    <?= csrf_field() ?>
    <div class="set-avatar-row">
      <?= avatar_html($preview, 'set-avatar') ?>
      <div class="set-avatar-info">
        <strong><?= e($me['display_name']) ?></strong>
        <span class="muted small">สมาชิกตั้งแต่ <?= e(thai_date($me['created_at'])) ?> · <?= e(Auth::sideLabel($me)) ?></span>
        <span class="set-avatar-actions">
          <label class="btn btn-ghost btn-sm set-file"><input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" data-avatar-input><?= $me['avatar_url'] ? 'เปลี่ยนรูป' : 'อัปโหลดรูป' ?></label>
          <?php if ($me['avatar_url']): ?><button type="submit" class="btn btn-sm btn-ghost set-danger-link" form="avatar-remove" data-confirm="ลบรูปโปรไฟล์? จะกลับไปแสดงอักษรแรกของชื่อแทน" data-confirm-title="ลบรูปโปรไฟล์" data-confirm-ok="ลบรูป">ลบรูป</button><?php endif; ?>
        </span>
        <small class="muted">JPG, PNG, WEBP ไม่เกิน 5 MB — ระบบครอปเป็นสี่เหลี่ยมจัตุรัสให้</small>
        <?= $err('avatar') ?>
      </div>
    </div>
    <label class="field"><span>ชื่อที่แสดง</span>
      <input type="text" name="display_name" value="<?= e($old['display_name']) ?>" maxlength="150" required autocomplete="name" placeholder="เช่น สมชาย ใจดี" data-count="set-name-count" data-preview-name>
      <span class="set-hint"><span>ใช้ชื่อจริง ชื่อเล่น หรือชื่อสำนักงานก็ได้</span><span id="set-name-count"><?= mb_strlen($old['display_name']) ?>/150</span></span>
      <?= $err('display_name') ?></label>
    <label class="field"><span>เบอร์โทร <span class="muted small">(ไม่บังคับ · ไม่แสดงต่อสาธารณะ)</span></span>
      <input type="tel" name="phone" value="<?= e($old['phone']) ?>" maxlength="20" autocomplete="tel" inputmode="tel" placeholder="เช่น 081 234 5678"><small class="muted">ใส่แล้วใช้เบอร์นี้เข้าสู่ระบบแทนอีเมลได้ (รหัสยืนยันยังส่งทางอีเมล)</small><?= $err('phone') ?></label>
    <div class="field"><span>เข้าสู่ระบบด้วย</span>
      <div class="set-readonly"><span><?= e(Auth::loginName($me['email'])) ?><?= !empty($me['phone_login']) ? ' หรือ ' . e($me['phone_login']) : '' ?></span><a class="pill-link" href="<?= e(url('account/email.php')) ?>"><?= $hasEmail ? 'เปลี่ยนอีเมล' : 'เพิ่มอีเมล' ?></a></div></div>
    <div class="set-actions">
      <a class="btn btn-ghost" href="<?= e(url('account/')) ?>">ยกเลิก</a>
      <button class="btn btn-primary">บันทึก</button>
    </div>
  </form>
  <aside class="set-aside">
    <h2>ตัวอย่างที่คนอื่นจะเห็น</h2>
    <div class="set-sample"><?= avatar_html($preview, 'set-avatar-sm') ?><strong data-preview-out><?= e($preview['display_name']) ?></strong><span class="muted small">หัวเว็บ</span></div>
    <div class="set-sample set-sample-col"><span class="set-sample-top"><strong data-preview-out><?= e($preview['display_name']) ?></strong><span class="set-stars" aria-label="5 ดาว">★★★★★</span></span><span class="muted small">“ไฟล์ใช้งานง่าย อธิบายครบ” · รีวิว</span></div>
    <p class="small">ชื่อนี้ใช้บนหัวเว็บ ในรีวิว และในใบเสร็จ<?= Auth::side($me) === 'accountant' ? ' — ชื่อสำนักงานในทำเนียบแก้ที่ <a class="pill-link" href="' . e(url('account/profile.php')) . '">โปรไฟล์ในทำเนียบ</a>' : '' ?></p>
  </aside>
</div>
<form method="post" id="avatar-remove" hidden><?= csrf_field() ?><input type="hidden" name="action" value="remove_avatar"></form>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
