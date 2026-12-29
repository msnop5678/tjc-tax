<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
// บัญชีรับเงินสำหรับนักบัญชีเท่านั้น (แอดมิน = เว็บขายเอง ไม่ต้องโอนให้ตัวเอง)
if (Auth::side($me) !== 'accountant' || !Auth::canSell($me)) redirect('account/products.php');
$acct = Shop::sellerAccount((int) $me['id']);
$banks = Shop::banks();
// ครั้งแรก: ดึงชื่อ เลขบัตร และที่อยู่จากข้อมูลผู้ให้บริการมาให้
$pv = Providers::find((int) $me['id']);
$d = $acct ?? ['legal_name' => $pv ? Providers::fullName($pv) : '', 'entity_type' => 'individual', 'tax_id' => $pv['national_id'] ?? '',
               'address' => $pv ? Providers::fullAddress($pv) : '', 'bank_code' => '', 'bank_account' => ''];
$d['address'] = (string) ($d['address'] ?? '');
$errors = [];

if (is_post()) {
    verify_csrf();
    $d = [
        'legal_name'   => str_limit(input('legal_name'), 200),
        'entity_type'  => input('entity_type') === 'company' ? 'company' : 'individual',
        'tax_id'       => preg_replace('/\D/', '', input('tax_id')),
        'address'      => str_limit(preg_replace('/\s+/u', ' ', input('address')), 500),
        'bank_code'    => input('bank_code'),
        'bank_account' => preg_replace('/\D/', '', input('bank_account')),
    ];
    if ($d['legal_name'] === '') $errors['legal_name'] = 'กรุณากรอกชื่อ-นามสกุล หรือชื่อนิติบุคคล';
    if (!Shop::validTaxId($d['tax_id'])) $errors['tax_id'] = 'เลขบัตรประชาชน / เลขผู้เสียภาษีไม่ถูกต้อง';
    if (mb_strlen($d['address']) < 15) $errors['address'] = 'กรุณากรอกที่อยู่ให้ครบ (บ้านเลขที่ ถนน ตำบล/แขวง อำเภอ/เขต จังหวัด รหัสไปรษณีย์)';
    if (!isset($banks[$d['bank_code']])) $errors['bank_code'] = 'กรุณาเลือกธนาคาร';
    if (!preg_match('/^\d{10,15}$/', $d['bank_account'])) $errors['bank_account'] = 'เลขบัญชี 10–15 หลัก';
    if (empty($_POST['agree'])) $errors['agree'] = 'กรุณายอมรับข้อตกลงผู้ขาย';

    if (!$errors) {
        Shop::saveSellerAccount((int) $me['id'], $d);
        flash('success', 'บันทึกข้อมูลผู้ขายเรียบร้อย');
        redirect(safe_next(input('next'), 'account/products.php'));
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = 'ข้อมูลผู้ขายและบัญชีรับเงิน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1>ข้อมูลผู้ขายและบัญชีรับเงิน</h1>
  <p>ใช้สำหรับโอนรายได้จากการขาย และออกหนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ) ข้อมูลนี้ไม่แสดงต่อสาธารณะ</p>
</div></section>
<div class="container narrow-lg">
  <form method="post" class="card form-stack" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e(input('next')) ?>">
    <?php if ($acct): ?>
      <p class="small"><?= $acct['verified'] ? '<span class="badge status-approved">✓ ตรวจสอบแล้ว</span>' : '<span class="badge status-pending">รอตรวจสอบ</span>' ?>
        ค่าธรรมเนียมแพลตฟอร์ม <?= e(rtrim(rtrim((string) $acct['commission_pct'], '0'), '.')) ?>% ต่อรายการขาย</p>
    <?php endif; ?>
    <div class="field"><span>ประเภทผู้ขาย</span>
      <label class="check"><input type="radio" name="entity_type" value="individual" <?= $d['entity_type'] !== 'company' ? 'checked' : '' ?>><span>บุคคลธรรมดา</span></label>
      <label class="check"><input type="radio" name="entity_type" value="company" <?= $d['entity_type'] === 'company' ? 'checked' : '' ?>><span>นิติบุคคล (บริษัท / ห้างหุ้นส่วน)</span></label>
    </div>
    <label class="field"><span>ชื่อ-นามสกุล / ชื่อนิติบุคคล (ตรงกับบัญชีธนาคาร)</span><input type="text" name="legal_name" value="<?= e($d['legal_name']) ?>" maxlength="200"><?= $err('legal_name') ?></label>
    <label class="field"><span>เลขบัตรประชาชน / เลขประจำตัวผู้เสียภาษี 13 หลัก</span><input type="text" name="tax_id" value="<?= e($d['tax_id']) ?>" inputmode="numeric" maxlength="17"><?= $err('tax_id') ?></label>
    <label class="field"><span>ที่อยู่ตามทะเบียน (ใช้ในหนังสือรับรองการหักภาษี ณ ที่จ่าย)</span><textarea name="address" rows="2" maxlength="500"><?= e($d['address']) ?></textarea><?= $err('address') ?></label>
    <div class="grid-2">
      <label class="field"><span>ธนาคาร</span>
        <select name="bank_code" class="bank-select"><option value="">เลือกธนาคาร</option>
          <?php foreach ($banks as $code => $name): $bi = Shop::bankIcon($code); ?><option value="<?= e($code) ?>" data-bg="<?= e($bi['bg']) ?>" data-fg="<?= e($bi['fg']) ?>" data-short="<?= e($bi['short']) ?>"<?= $bi['logo'] ? ' data-logo="' . e($bi['logo']) . '"' : '' ?> <?= $code === $d['bank_code'] ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
        </select><?= $err('bank_code') ?></label>
      <label class="field"><span>เลขที่บัญชี</span><input type="text" name="bank_account" value="<?= e($d['bank_account']) ?>" inputmode="numeric" maxlength="20"><?= $err('bank_account') ?></label>
    </div>
    <div class="agreement small">
      <strong>ข้อตกลงผู้ขาย (สรุป)</strong>
      <ul>
        <li>ฉันเป็นเจ้าของผลงาน หรือมีสิทธิ์นำมาขาย ไม่ละเมิดลิขสิทธิ์ผู้อื่น</li>
        <li>ไฟล์ไม่มีไวรัส มัลแวร์ หรือ Macro ที่เป็นอันตราย และไม่มีข้อมูลส่วนบุคคลของลูกค้าจริง</li>
        <li>แพลตฟอร์มหักค่าธรรมเนียมตามอัตราที่กำหนด และโอนรายได้ส่วนที่เหลือตามรอบ</li>
        <li>แพลตฟอร์มมีสิทธิ์ระงับสินค้าที่ไม่เป็นไปตามข้อตกลง</li>
      </ul>
    </div>
    <label class="check"><input type="checkbox" name="agree" value="1" <?= $acct ? 'checked' : '' ?>><span>ยอมรับข้อตกลงผู้ขาย</span></label><?= $err('agree') ?>
    <div class="set-actions"><button class="btn btn-primary">บันทึก</button></div>
  </form>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
