<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ข้อมูลยืนยันตัวตนผู้ให้บริการ: ต้องกรอกก่อนลงโปรไฟล์ในทำเนียบหรือลงขายไฟล์
$me = Auth::requireLogin();
if (Auth::side($me) === 'admin') redirect('account/');

$uid = (int) $me['id'];
$existing = Providers::find($uid);
// ผู้ให้บริการใหม่ต้องยืนยันอีเมลก่อน (ลูกค้า/ระบบจะติดต่อทางอีเมลนี้ และกันการสมัครด้วยอีเมลของคนอื่น)
if (!$existing && EmailVerification::pending($me)) {
    flash('error', 'กรุณายืนยันอีเมลก่อนสมัครเป็นผู้ให้บริการ — กดลิงก์ในอีเมลที่เราส่งไป หรือกด "ส่งลิงก์ใหม่"');
    redirect('account/');
}
$positions = Providers::positions();
$office = Accountants::findByUser($uid);
$next = input('next');

$d = $existing ?? [
    'title' => '', 'first_name' => '', 'last_name' => '', 'national_id' => '', 'address_line' => '',
    'postcode' => '', 'province' => '', 'district' => '', 'subdistrict' => '', 'work_type' => '',
];
$posIds = $existing['position_ids'] ?? [];
$errors = [];

if (is_post()) {
    verify_csrf();
    [$d, $posIds, $errors] = Providers::validate($uid, $_POST);
    if (!$errors) {
        Providers::save($uid, $d, $posIds);
        Auth::login($uid);   // โหลด role ใหม่ (ลูกค้า → นักบัญชี)
        flash('success', $existing ? 'บันทึกข้อมูลเรียบร้อย' : 'ยืนยันตัวตนเรียบร้อย ตอนนี้ลงโปรไฟล์และลงขายไฟล์ได้แล้ว');
        redirect(safe_next($next, $office ? 'account/' : 'account/profile.php'));
    }
}

$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';
// ตัวเลือกที่อยู่ (กรณีปิด JavaScript หรือกลับมาแก้ไข)
$addr = Providers::addressOptions((string) $d['postcode']);
$provinces = array_values(array_unique(array_column($addr, 'province')));
$districts = array_values(array_unique(array_column(array_filter($addr, fn($r) => $d['province'] === '' || $r['province'] === $d['province']), 'district')));
$subs = array_values(array_unique(array_column(array_filter($addr, fn($r) => ($d['province'] === '' || $r['province'] === $d['province']) && ($d['district'] === '' || $r['district'] === $d['district'])), 'subdistrict')));
$posNames = array_column($positions, 'name', 'id');

$pageTitle = 'ข้อมูลผู้ให้บริการ';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1>ข้อมูลผู้ให้บริการ</h1>
  <p>กรอกครั้งเดียวก่อนลงโปรไฟล์รับงานหรือลงขายไฟล์ — ใช้ยืนยันตัวตนเพื่อความน่าเชื่อถือ เลขบัตรประชาชนและที่อยู่จะไม่แสดงต่อสาธารณะ</p>
</div></section>

<div class="container">
  <ol class="pv-steps" aria-label="ขั้นตอน">
    <li class="is-current" aria-current="step"><span>1</span>ข้อมูลผู้ให้บริการ</li>
    <li class="<?= $office ? 'is-done' : '' ?>"><span>2</span>โปรไฟล์ในทำเนียบ</li>
    <li><span>3</span>ลงขายไฟล์ (ถ้าต้องการ)</li>
  </ol>
  <?php if ($errors): ?><div class="alert alert-error">กรุณาตรวจสอบข้อมูลที่ไฮไลต์ไว้</div><?php endif; ?>

  <div class="pv-layout">
    <form method="post" class="pv-form" id="provider-form" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">

      <fieldset class="card pv-card">
        <legend>ข้อมูลส่วนตัว</legend>
        <div class="pv-grid">
          <label class="field pv-title"><span>คำนำหน้าชื่อ *</span>
            <select name="title" data-pv="title"><option value="">เลือก</option>
              <?php foreach (Providers::TITLES as $t): ?><option <?= $t === $d['title'] ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
            </select><?= $err('title') ?></label>
          <label class="field"><span>ชื่อ *</span>
            <input type="text" name="first_name" value="<?= e($d['first_name']) ?>" maxlength="100" autocomplete="given-name" data-pv="first_name"><?= $err('first_name') ?></label>
          <label class="field"><span>นามสกุล *</span>
            <input type="text" name="last_name" value="<?= e($d['last_name']) ?>" maxlength="100" autocomplete="family-name" data-pv="last_name"><?= $err('last_name') ?></label>
        </div>
        <label class="field"><span>เลขบัตรประชาชน *</span>
          <input type="text" name="national_id" value="<?= e($d['national_id']) ?>" inputmode="numeric" maxlength="17" placeholder="13 หลัก" autocomplete="off" data-pv="national_id">
          <small>ใช้ยืนยันตัวตนเท่านั้น ไม่แสดงต่อสาธารณะ (1 บัตรต่อ 1 บัญชี)</small><?= $err('national_id') ?></label>
      </fieldset>

      <fieldset class="card pv-card">
        <legend>ที่อยู่ตามบัตรประชาชน</legend>
        <label class="field"><span>รายละเอียดที่อยู่ *</span>
          <textarea name="address_line" rows="2" maxlength="255" placeholder="บ้านเลขที่ หมู่ ซอย ถนน" data-pv="address_line"><?= e($d['address_line']) ?></textarea><?= $err('address_line') ?></label>
        <div class="grid-2 pv-addr" data-api="<?= e(url('api/address.php')) ?>">
          <label class="field"><span>รหัสไปรษณีย์ *</span>
            <input type="text" name="postcode" value="<?= e($d['postcode']) ?>" inputmode="numeric" maxlength="5" placeholder="เช่น 10110" autocomplete="postal-code" data-pv="postcode">
            <small class="pv-zip-hint" aria-live="polite"></small><?= $err('postcode') ?></label>
          <label class="field"><span>จังหวัด *</span>
            <select name="province" data-pv="province"><option value="">— กรอกรหัสไปรษณีย์ก่อน —</option>
              <?php foreach ($provinces as $v): ?><option <?= $v === $d['province'] ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select></label>
          <label class="field"><span>อำเภอ / เขต *</span>
            <select name="district" data-pv="district"><option value="">— เลือก —</option>
              <?php foreach ($districts as $v): ?><option <?= $v === $d['district'] ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select></label>
          <label class="field"><span>ตำบล / แขวง *</span>
            <select name="subdistrict" data-pv="subdistrict"><option value="">— เลือก —</option>
              <?php foreach ($subs as $v): ?><option <?= $v === $d['subdistrict'] ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select><?= $err('subdistrict') ?></label>
        </div>
      </fieldset>

      <fieldset class="card pv-card">
        <legend>รูปแบบงานที่รับ *</legend>
        <p class="muted small">ผู้ว่าจ้างกรองหาได้ว่าต้องการฟรีแลนซ์หรือพนักงานประจำ</p>
        <div class="side-pick pv-work">
          <?php foreach (Providers::WORK_TYPES as $k => $w): ?>
            <label class="side-opt">
              <input type="radio" name="work_type" value="<?= e($k) ?>" <?= $d['work_type'] === $k ? 'checked' : '' ?> data-pv="work_type" data-label="<?= e($w['label']) ?>">
              <span><strong><?= e($w['label']) ?></strong><small><?= e($w['desc']) ?></small></span>
            </label>
          <?php endforeach; ?>
        </div>
        <?= $err('work_type') ?>
      </fieldset>

      <fieldset class="card pv-card">
        <legend>ตำแหน่ง / งานบัญชีที่ทำได้ *</legend>
        <p class="muted small">เลือกได้หลายข้อ — ใช้จับคู่กับคนที่กำลังตามหานักบัญชี</p>
        <div class="pos-chips">
          <?php foreach ($positions as $p): $pid = (int) $p['id']; ?>
            <label class="pos-chip"><input type="checkbox" name="positions[]" value="<?= $pid ?>" <?= in_array($pid, $posIds, true) ? 'checked' : '' ?> data-pv="positions" data-label="<?= e($p['name']) ?>"><span><?= e($p['name']) ?></span></label>
          <?php endforeach; ?>
        </div>
        <?= $err('positions') ?>
      </fieldset>

      <div class="card pv-card">
        <label class="check"><input type="checkbox" name="consent" value="1" <?= $existing || !empty($_POST['consent']) ? 'checked' : '' ?>>
          <span>ยินยอมให้เว็บไซต์เก็บข้อมูลนี้เพื่อยืนยันตัวตน และออกเอกสารภาษี (เช่น หนังสือรับรองการหักภาษี ณ ที่จ่าย) ตาม พ.ร.บ.คุ้มครองข้อมูลส่วนบุคคล (<a href="<?= e(url('privacy.php')) ?>" target="_blank">อ่านนโยบายความเป็นส่วนตัว</a>)</span></label>
        <?= $err('consent') ?>
      </div>

      <div class="form-actions">
        <a class="btn btn-ghost" href="<?= e(url('account/')) ?>">ยกเลิก</a>
        <button class="btn btn-primary btn-lg">บันทึก และไปต่อ →</button>
      </div>
    </form>

    <aside class="pv-preview" aria-label="ตัวอย่างข้อมูล">
      <div class="card">
        <span class="pv-preview-tag">ตัวอย่าง · แสดงต่อสาธารณะ</span>
        <div class="pv-person">
          <span class="adm-avatar pv-avatar" id="pv-avatar"><?= e(mb_substr($d['first_name'] ?: $me['display_name'], 0, 1)) ?></span>
          <div>
            <strong id="pv-public-name" data-fallback="<?= e($me['display_name']) ?>"><?= e($d['first_name'] !== '' ? $d['first_name'] . ' ' . mb_substr($d['last_name'], 0, 1) . '.' : $me['display_name']) ?></strong>
            <span class="muted small" id="pv-public-area"><?= e($d['province'] ?: 'จังหวัด') ?></span>
          </div>
        </div>
        <p id="pv-work"><?php if ($d['work_type']): ?><span class="work-badge work-<?= e($d['work_type']) ?>"><?= e(Providers::workLabel($d['work_type'])) ?></span><?php else: ?><span class="muted small">ยังไม่ได้เลือกรูปแบบงาน</span><?php endif; ?></p>
        <div class="pos-list" id="pv-positions">
          <?php foreach ($posIds as $pid): if (isset($posNames[$pid])): ?><span class="chip"><?= e($posNames[$pid]) ?></span><?php endif; endforeach; ?>
          <?php if (!$posIds): ?><span class="muted small">ยังไม่ได้เลือกตำแหน่ง</span><?php endif; ?>
        </div>
      </div>
      <div class="card pv-private">
        <span class="pv-preview-tag is-private">ข้อมูลยืนยันตัวตน · ไม่เปิดเผย</span>
        <dl>
          <dt>ชื่อ-นามสกุล</dt><dd id="pv-fullname"><?= e(trim($d['title'] . $d['first_name'] . ' ' . $d['last_name']) ?: '—') ?></dd>
          <dt>เลขบัตรประชาชน</dt><dd id="pv-id"><?= e(Providers::maskId((string) $d['national_id']) ?: '—') ?></dd>
          <dt>ที่อยู่</dt><dd id="pv-address"><?= e($d['subdistrict'] !== '' ? Providers::fullAddress($d) : ($d['address_line'] ?: '—')) ?></dd>
        </dl>
      </div>
    </aside>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
