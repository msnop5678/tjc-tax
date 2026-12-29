<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
// ต้องกรอกข้อมูลผู้ให้บริการ (ยืนยันตัวตน) ก่อนลงโปรไฟล์ในทำเนียบ
$provider = Providers::find((int) $me['id']);
if (!$provider) {
    flash('warn', 'กรอกข้อมูลผู้ให้บริการก่อน แล้วค่อยลงโปรไฟล์ในทำเนียบนักบัญชี');
    redirect('account/provider.php?next=' . rawurlencode(url('account/profile.php')));
}
$profile = Accountants::findByUser((int) $me['id']);
$services = Accountants::services();

$d = $profile ?? [
    'office_name' => '', 'province' => $provider['province'], 'district' => $provider['district'], 'address' => '', 'phone' => $me['phone'] ?? '',
    'line_id' => '', 'license_cpa' => '', 'license_ta' => '', 'description' => '',
];
$selected = $profile ? Accountants::serviceMap((int) $profile['id']) : [];
$errors = [];

if (is_post()) {
    verify_csrf();
    [$d, $selected, $errors] = Accountants::validate($_POST);
    if (!$errors) {
        $isNew = !$profile;
        $wasVerified = $profile && $profile['is_verified'];
        $profile = Accountants::save((int) $me['id'], $d, $selected);
        flash('success', $isNew ? 'สร้างโปรไฟล์สำนักงานเรียบร้อย ตอนนี้ลูกค้าค้นหาคุณเจอแล้ว'
            : ($wasVerified && !$profile['is_verified'] ? 'บันทึกข้อมูลเรียบร้อย — เลขใบอนุญาตเปลี่ยน ทีมงานจะตรวจสอบอีกครั้งก่อนแสดงป้ายยืนยัน' : 'บันทึกข้อมูลเรียบร้อย'));
        redirect('account/profile.php');
    }
}

$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = $profile ? 'แก้ไขข้อมูลสำนักงาน' : 'สร้างโปรไฟล์สำนักงาน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero">
  <div class="container">
    <h1><?= e($pageTitle) ?></h1>
    <?php if ($profile): ?>
      <p><a class="pill-link" href="<?= e(url('accountant.php?slug=' . rawurlencode($profile['slug']))) ?>">ดูหน้าโปรไฟล์ของคุณ</a></p>
    <?php else: ?>
      <p>ข้อมูลนี้จะแสดงต่อสาธารณะในทำเนียบนักบัญชี</p>
    <?php endif; ?>
  </div>
</section>

<div class="container narrow-lg">
  <?php if ($errors): ?><div class="alert alert-error">กรุณาตรวจสอบข้อมูลที่ไฮไลต์ไว้</div><?php endif; ?>
  <form method="post" class="form-stack" novalidate>
    <?= csrf_field() ?>
    <fieldset class="card">
      <legend>ข้อมูลสำนักงาน</legend>
      <label class="field"><span>ชื่อสำนักงาน *</span>
        <input type="text" name="office_name" value="<?= e($d['office_name']) ?>" maxlength="200" required><?= $err('office_name') ?></label>
      <div class="grid-2">
        <label class="field"><span>จังหวัด *</span>
          <select name="province" required>
            <option value="">เลือกจังหวัด</option>
            <?php foreach (thai_provinces() as $p): ?><option <?= $p === $d['province'] ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
          </select><?= $err('province') ?></label>
        <label class="field"><span>อำเภอ / เขต</span>
          <input type="text" name="district" value="<?= e($d['district']) ?>" maxlength="100"><?= $err('district') ?></label>
      </div>
      <label class="field"><span>ที่อยู่</span>
        <textarea name="address" rows="2" maxlength="500"><?= e($d['address']) ?></textarea><?= $err('address') ?></label>
      <div class="grid-2">
        <label class="field"><span>เบอร์โทร</span>
          <input type="tel" name="phone" value="<?= e($d['phone']) ?>" maxlength="20"><?= $err('phone') ?></label>
        <label class="field"><span>LINE ID</span>
          <input type="text" name="line_id" value="<?= e($d['line_id']) ?>" maxlength="100"><?= $err('line_id') ?></label>
        <label class="field"><span>เลขผู้สอบบัญชีรับอนุญาต (CPA)</span>
          <input type="text" name="license_cpa" value="<?= e($d['license_cpa']) ?>" maxlength="30"><?= $err('license_cpa') ?></label>
        <label class="field"><span>เลขผู้สอบบัญชีภาษีอากร (TA)</span>
          <input type="text" name="license_ta" value="<?= e($d['license_ta']) ?>" maxlength="30"><?= $err('license_ta') ?></label>
      </div>
      <p class="muted small">เลขใบอนุญาต CPA / TA จะแสดงในทำเนียบหลังทีมงานตรวจสอบแล้ว<?= $profile && !$profile['is_verified'] && ($profile['license_cpa'] || $profile['license_ta']) ? ' — <strong>ตอนนี้รอตรวจสอบ</strong>' : '' ?> · ถ้าแก้เลขใบอนุญาตหลังตรวจแล้ว ต้องรอตรวจใหม่</p>
      <label class="field"><span>แนะนำสำนักงาน</span>
        <textarea name="description" rows="6" maxlength="5000" placeholder="ประสบการณ์ ลูกค้าที่ดูแล จุดเด่นของสำนักงาน"><?= e($d['description']) ?></textarea><?= $err('description') ?></label>
    </fieldset>

    <fieldset class="card">
      <legend>บริการและราคาเริ่มต้น *</legend>
      <p class="muted small">เลือกบริการที่รับทำ ใส่ราคาเริ่มต้นได้ (เว้นว่าง = สอบถามราคา)</p>
      <?= $err('services') ?>
      <div class="service-list">
        <?php foreach ($services as $s): $sid = (int) $s['id']; $on = array_key_exists($sid, $selected); ?>
          <div class="service-row">
            <label class="check"><input type="checkbox" name="services[]" value="<?= $sid ?>" <?= $on ? 'checked' : '' ?>> <span><?= e($s['name']) ?></span></label>
            <input type="text" inputmode="numeric" name="price[<?= $sid ?>]" value="<?= $on && $selected[$sid] !== null ? e((string) $selected[$sid]) : '' ?>" placeholder="ราคาเริ่มต้น (บาท)" aria-label="ราคาเริ่มต้น <?= e($s['name']) ?>">
          </div>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <div class="form-actions">
      <a class="btn btn-ghost" href="<?= e(url('account/')) ?>">ยกเลิก</a>
      <button class="btn btn-primary"><?= $profile ? 'บันทึก' : 'สร้างโปรไฟล์' ?></button>
    </div>
  </form>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
