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

$pageTitle = 'ข้อมูลส่วนตัวของฉัน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1>ข้อมูลส่วนตัวของฉัน</h1>
  <p>ดาวน์โหลดสำเนาข้อมูลของคุณ หรือลบบัญชี ตามสิทธิใน <a href="<?= e(url('privacy.php')) ?>">นโยบายความเป็นส่วนตัว</a></p>
</div></section>
<div class="container narrow-lg">
  <div class="card">
    <h2 class="card-title">ดาวน์โหลดข้อมูลของฉัน</h2>
    <p>ไฟล์ JSON ที่รวมข้อมูลบัญชี ข้อมูลผู้ให้บริการ โปรไฟล์สำนักงาน คำสั่งซื้อ รายการขาย การโอนรายได้ รีวิวที่เขียน และข้อความที่ส่งถึงเรา</p>
    <a class="btn btn-primary" href="<?= e(url('account/data.php?download=1')) ?>">ดาวน์โหลด (.json)</a>
  </div>

  <div class="card danger-zone" id="delete">
    <h2 class="card-title">ลบบัญชี</h2>
    <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
    <p><strong>เมื่อลบแล้วจะกู้คืนไม่ได้</strong></p>
    <ul>
      <li>เข้าสู่ระบบด้วยบัญชีนี้ไม่ได้อีก และไฟล์ที่ซื้อไว้จะดาวน์โหลดไม่ได้ (ควรดาวน์โหลดเก็บไว้ก่อน)</li>
      <li>ลบข้อมูลยืนยันตัวตน บัญชีรับเงิน โปรไฟล์ในทำเนียบ (รวมถึงคำขอติดต่อและรีวิวที่ได้รับ) และซ่อนสินค้าที่ลงขาย</li>
      <li>รีวิวที่คุณเคยเขียนจะยังแสดง แต่เปลี่ยนชื่อเป็น "<?= e(AccountData::DELETED_NAME) ?>"</li>
      <li>ประวัติคำสั่งซื้อ ข้อมูลใบกำกับภาษี และเอกสารการโอนเงินหรือหัก ณ ที่จ่าย จะเก็บไว้ตามที่กฎหมายบัญชีและภาษีกำหนด</li>
    </ul>
    <?php if ($blockers): ?>
      <div class="alert alert-error"><strong>ยังลบบัญชีไม่ได้:</strong><ul><?php foreach ($blockers as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul></div>
    <?php else: ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <input type="text" name="username" value="<?= e(Auth::loginName($me['email'])) ?>" autocomplete="username" hidden>
        <label class="field"><span>รหัสผ่าน</span>
          <input type="password" name="password" required autocomplete="current-password"><?= $err('password') ?></label>
        <label class="field"><span>พิมพ์คำว่า <strong><?= e($confirmWord) ?></strong> เพื่อยืนยัน</span>
          <input type="text" name="confirm" required autocomplete="off"><?= $err('confirm') ?></label>
        <button class="btn btn-danger">ลบบัญชีถาวร</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
