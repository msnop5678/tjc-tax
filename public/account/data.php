<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ข้อมูลส่วนตัวของฉัน (PDPA): ดาวน์โหลดข้อมูล + ลบบัญชี
$me = Auth::requireLogin();
$uid = (int) $me['id'];
$confirmWord = 'ลบบัญชี';

if (input('download') === '1') {
    $json = json_encode(AccountData::export($uid), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="my-data-' . date('Ymd') . '.json"');
    header('Cache-Control: no-store');
    echo $json;
    exit;
}

$blockers = AccountData::deleteBlockers($me);
$errors = [];
if (is_post() && input('action') === 'delete') {
    verify_csrf();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if ($blockers) {
        $errors['form'] = 'ยังลบบัญชีไม่ได้ ดูเหตุผลด้านล่าง';
    } elseif ($mins = Auth::loginLockedMinutes($me['email'], $ip)) {
        $errors['form'] = "ใส่รหัสผ่านผิดหลายครั้งเกินไป กรุณารอประมาณ {$mins} นาที";
    } else {
        if (!Auth::verifyPassword($uid, (string) ($_POST['password'] ?? ''))) {
            $errors['password'] = 'รหัสผ่านไม่ถูกต้อง';
            Auth::recordLoginFailure($me['email'], $ip);
        }
        if (trim((string) ($_POST['confirm'] ?? '')) !== $confirmWord) $errors['confirm'] = "กรุณาพิมพ์คำว่า \"$confirmWord\" ให้ตรง";
    }
    if (!$errors) {
        [$email, $name] = [$me['email'], $me['display_name']];
        AccountData::delete($uid);
        Mail::queue($email, $name, 'account_deleted');   // ส่งถึงอีเมลเดิม (บัญชีชื่อผู้ใช้ไม่มีอีเมล → ข้าม)
        Auth::logout();
        flash('success', 'ลบบัญชีเรียบร้อยแล้ว ขอบคุณที่ใช้บริการ');
        redirect('');
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = 'ข้อมูลส่วนตัว';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
$setTitle = 'ข้อมูลส่วนตัว';
$setLead = 'สิทธิ์ของคุณตาม <a href="' . e(url('privacy.php')) . '">นโยบายความเป็นส่วนตัว</a> (PDPA) — ดาวน์โหลดสำเนาข้อมูล หรือลบบัญชี';
require APP_ROOT . '/src/views/settings_head.php';
?>
<section class="card set-card set-status-row">
  <span class="set-ico is-gold" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg></span>
  <div class="set-status-main">
    <h2 class="set-card-title">ดาวน์โหลดข้อมูลของฉัน</h2>
    <span class="small">ไฟล์ JSON: บัญชี ข้อมูลผู้ให้บริการ โปรไฟล์สำนักงาน คำสั่งซื้อ รายการขาย การโอนรายได้ รีวิวที่เขียน และข้อความที่ส่งถึงเรา</span>
  </div>
  <a class="btn btn-ghost set-gold-outline" href="<?= e(url('account/data.php?download=1')) ?>">ดาวน์โหลด (.json)</a>
</section>

<details class="card set-card danger-zone set-delete" id="delete"<?= $errors ? ' open' : '' ?>>
  <summary>
    <span class="set-status-main"><strong class="set-danger-title">ลบบัญชีถาวร</strong><span class="small muted">กู้คืนไม่ได้ — ดาวน์โหลดข้อมูลเก็บไว้ก่อน</span></span>
    <span class="btn btn-ghost btn-sm set-danger-link">ต้องการลบบัญชี</span>
  </summary>
  <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
  <?php if ($blockers): ?>
    <div class="set-blockers"><strong>ยังลบบัญชีไม่ได้ เพราะ</strong><ul><?php foreach ($blockers as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <ul class="set-checklist set-cols">
    <li class="is-no">เข้าสู่ระบบไม่ได้อีก ไฟล์ที่ซื้อดาวน์โหลดไม่ได้</li>
    <li class="is-no">ลบข้อมูลยืนยันตัวตน บัญชีรับเงิน โปรไฟล์ในทำเนียบ (รวมคำขอติดต่อและรีวิวที่ได้รับ) และซ่อนสินค้าที่ลงขาย</li>
    <li>รีวิวที่คุณเขียนยังแสดง แต่ชื่อเปลี่ยนเป็น “<?= e(AccountData::DELETED_NAME) ?>”</li>
    <li>เก็บคำสั่งซื้อ ใบกำกับภาษี นัดปรึกษาและการชำระเงิน และเอกสารการโอนเงิน/หัก ณ ที่จ่าย ตามที่กฎหมายกำหนด</li>
  </ul>
  <?php if (!$blockers): ?>
    <form method="post" novalidate class="set-inline">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
      <label class="field"><span>รหัสผ่าน</span>
        <input type="password" name="password" required autocomplete="current-password"><?= $err('password') ?></label>
      <label class="field"><span>พิมพ์ “<?= e($confirmWord) ?>” เพื่อยืนยัน</span>
        <input type="text" name="confirm" required autocomplete="off"><?= $err('confirm') ?></label>
      <button class="btn btn-danger" data-confirm="ลบบัญชีถาวร? ข้อมูลจะถูกลบและกู้คืนไม่ได้" data-confirm-title="ลบบัญชีถาวร" data-confirm-ok="ลบบัญชี">ลบบัญชีถาวร</button>
    </form>
  <?php endif; ?>
</details>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>