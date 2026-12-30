<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$uid = (int) $me['id'];
if (!Auth::canSell($me)) redirect('account/products.php');
$isAdmin = $me['role'] === 'admin';   // เว็บขายเอง: ไม่ต้องมีบัญชีรับเงิน และเผยแพร่ได้ทันที
$cfg = $GLOBALS['config']['shop'];

$existing = null;
if ($id = (int) input('id')) {
    $existing = Shop::find($id);
    if (!$existing || (int) $existing['seller_id'] !== $uid) not_found();
}
// สินค้าที่ผู้ดูแลระงับ: ผู้ขายแก้หรือส่งตรวจเองไม่ได้ จนกว่าผู้ดูแลจะเปิดขายหรือตีกลับให้แก้
$locked = $existing && $existing['status'] === 'suspended';
if ($locked && is_post()) {
    verify_csrf();
    flash('error', 'สินค้านี้ถูกระงับโดยผู้ดูแลระบบ แก้ไขไม่ได้ — ติดต่อทีมงานหากต้องการอุทธรณ์');
    redirect('account/product-edit.php?id=' . (int) $existing['id']);
}
$seller = Shop::sellerAccount($uid);
$categories = Shop::categories();

$d = $existing ? [
    'title' => $existing['title'], 'category_id' => (int) $existing['category_id'], 'description' => $existing['description'],
    'price_baht' => rtrim(rtrim(number_format($existing['price_satang'] / 100, 2, '.', ''), '0'), '.'), 'license_type' => $existing['license_type'],
] : ['title' => '', 'category_id' => 0, 'description' => '', 'price_baht' => '', 'license_type' => 'single_business'];
$errors = [];

if (is_post()) {
    // ไฟล์ใหญ่เกิน post_max_size → PHP ทิ้งข้อมูลทั้งหมด (รวม CSRF) ต้องแจ้งให้ชัด
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('error', 'ไฟล์ใหญ่เกินกำหนด (สูงสุด ' . $cfg['max_file_mb'] . ' MB)');
        redirect(url('account/product-edit.php') . ($existing ? '?id=' . (int) $existing['id'] : ''));
    }
    verify_csrf();
    [$d, $errors] = Shop::validateProduct($_POST);
    $submit = input('action') === 'submit';

    $file = null;
    if (($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        [$file, $fileErr] = Uploads::storeProductFile($_FILES['file']);
        if ($fileErr) $errors['file'] = $fileErr;
    } elseif (!$existing || !Shop::newestFile((int) $existing['id'])) {
        if ($submit) $errors['file'] = 'กรุณาแนบไฟล์ที่จะขาย';
    }

    $deleteIds = array_map('intval', (array) ($_POST['delete_images'] ?? []));
    $currentImgCount = $existing ? count(Shop::images((int) $existing['id'])) - count($deleteIds) : 0;
    $imgs = Uploads::normalizeMulti($_FILES['images'] ?? null);
    if ($currentImgCount + count($imgs) > $cfg['max_images']) {
        $errors['images'] = 'รูปตัวอย่างไม่เกิน ' . $cfg['max_images'] . ' รูป';
        $imgs = [];
    }
    $newImages = [];
    foreach ($imgs as $img) {
        [$url, $imgErr] = Uploads::storeImage($img);
        if ($imgErr) { $errors['images'] = $img['name'] . ': ' . $imgErr; continue; }
        $newImages[] = $url;
    }
    if ($submit && !$seller && !$isAdmin) $errors['seller'] = 'กรอกข้อมูลผู้ขายก่อนส่งตรวจสอบ';
    if ($submit && !isset($errors['images']) && $currentImgCount + count($newImages) < 1) $errors['images'] = 'ใส่รูปตัวอย่างอย่างน้อย 1 รูป (เช่น ภาพหน้าจอของไฟล์)';

    if ($errors) {
        // ไม่บันทึก → ลบรูปที่เพิ่งอัปโหลดทิ้ง (ไฟล์สินค้าเก็บไว้ไม่ได้เพราะไม่มีแถวอ้างอิง จึงลบด้วย)
        foreach ($newImages as $u) Uploads::deleteImage($u);
        if ($file) @unlink(Uploads::absolutePath($file['storage_path']));
    } else {
        $pid = Shop::saveProduct($uid, $d, $existing, $file, $newImages, $deleteIds, $submit);
        if ($submit && $isAdmin) {
            if (Shop::approve($pid, $uid)) flash('success', 'เผยแพร่สินค้าในร้านแล้ว');
            else flash('error', 'บันทึกแล้วแต่ยังไม่เผยแพร่: ' . (Scanner::hasInfected($pid) ? 'ตรวจพบมัลแวร์ในไฟล์' : 'ไม่พบไฟล์ของสินค้านี้ในระบบ') . ' กรุณาอัปโหลดไฟล์ใหม่');
        } else {
            if ($submit) Notify::productSubmitted($pid);
            flash('success', $submit ? 'ส่งให้ทีมงานตรวจสอบแล้ว โดยปกติใช้เวลาไม่เกิน 1–2 วันทำการ' : 'บันทึกร่างแล้ว');
        }
        redirect($submit ? 'account/products.php' : 'account/product-edit.php?id=' . $pid);
    }
}

$images = $existing ? Shop::images((int) $existing['id']) : [];
$curFile = $existing ? Database::pdo()->query('SELECT * FROM product_files WHERE product_id = ' . (int) $existing['id'] . ' ORDER BY version DESC LIMIT 1')->fetch() : null;
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';

$pageTitle = $existing ? 'แก้ไขสินค้า' : 'ลงขายไฟล์ใหม่';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1><?= e($pageTitle) ?></h1>
  <?php if ($existing): ?><p>สถานะ: <span class="badge status-<?= e($existing['status']) ?>"><?= e(Shop::STATUS_LABELS[$existing['status']]) ?></span>
    <?php if ($existing['reject_reason']): ?><span class="error small"> · <?= e($existing['reject_reason']) ?></span><?php endif; ?></p><?php endif; ?>
</div></section>

<div class="container narrow-lg">
<?php if ($locked): ?><div class="alert alert-error">สินค้านี้ถูก<strong>ระงับโดยผู้ดูแลระบบ</strong> จึงแก้ไขหรือส่งตรวจไม่ได้ในตอนนี้ — หากต้องการอุทธรณ์ กรุณาติดต่อทีมงาน</div><?php endif; ?>
  <?php if ($errors): ?><div class="alert alert-error alert-act"><span>กรุณาตรวจสอบข้อมูล<?= isset($errors['seller']) ? ' — ' . e($errors['seller']) : '' ?></span><?= isset($errors['seller']) ? '<a class="btn btn-sm btn-outline" href="' . e(url('account/seller.php') . '?next=' . rawurlencode($_SERVER['REQUEST_URI'])) . '">กรอกข้อมูลผู้ขาย</a>' : '' ?></div><?php endif; ?>
  <?php if ($existing && $existing['status'] === 'approved'): ?>
    <div class="alert alert-warn">สินค้านี้วางขายอยู่ เมื่อบันทึกการแก้ไข สินค้าจะถูกซ่อนจนกว่าทีมงานจะตรวจสอบใหม่</div>
  <?php endif; ?>

  <form method="post" class="form-stack" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <fieldset class="card">
      <legend>ข้อมูลสินค้า</legend>
      <label class="field"><span>ชื่อสินค้า</span><input type="text" name="title" value="<?= e($d['title']) ?>" maxlength="150" placeholder="เช่น ไฟล์ Excel คำนวณเงินเดือน ประกันสังคม และภาษี หัก ณ ที่จ่าย ปี 2569"><?= $err('title') ?></label>
      <div class="grid-2">
        <label class="field"><span>หมวดหมู่</span>
          <select name="category_id"><option value="">เลือกหมวดหมู่</option>
            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $d['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
          </select><?= $err('category_id') ?></label>
        <label class="field"><span>ราคา (บาท)</span><input type="text" name="price" value="<?= e((string) $d['price_baht']) ?>" inputmode="decimal" placeholder="เช่น 299 (0 = แจกฟรี)"><?= $err('price') ?>
          <?php if ($seller && !$isAdmin): ?><small>คุณได้รับ <?= e((string) (100 - (float) $seller['commission_pct'])) ?>% หลังหักค่าธรรมเนียมแพลตฟอร์ม</small><?php endif; ?></label>
      </div>
      <label class="field"><span>รายละเอียด</span><textarea name="description" rows="8" maxlength="10000" placeholder="ไฟล์นี้ใช้ทำอะไร · มีชีตอะไรบ้าง · ใช้กับ Excel เวอร์ชันไหน · มีคู่มือหรือไม่ · เหมาะกับใคร"><?= e($d['description']) ?></textarea><?= $err('description') ?></label>
      <fieldset class="radio-group"><legend class="small">สิทธิ์การใช้งานของผู้ซื้อ</legend>
        <?php foreach (Shop::LICENSE_LABELS as $k => $label): ?>
          <label class="check"><input type="radio" name="license_type" value="<?= e($k) ?>" <?= $k === $d['license_type'] ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
        <?php endforeach; ?><?= $err('license_type') ?>
      </fieldset>
    </fieldset>

    <fieldset class="card">
      <legend>ไฟล์ที่ขาย</legend>
      <?php if ($curFile): ?>
        <p class="small">ไฟล์ปัจจุบัน: <a class="pill-link is-file" href="<?= e(url('download.php?product=' . (int) $existing['id'])) ?>" title="ดาวน์โหลดไฟล์"><?= e($curFile['file_name']) ?></a> (<?= e(Uploads::humanSize((int) $curFile['size_bytes'])) ?>, เวอร์ชัน <?= (int) $curFile['version'] ?>)</p>
        <p class="muted small">อัปโหลดไฟล์ใหม่ = ออกเวอร์ชันใหม่ ผู้ซื้อเดิมจะได้เวอร์ชันใหม่หลังผ่านการตรวจ ระหว่างนั้นยังดาวน์โหลดเวอร์ชันเดิมได้</p>
      <?php endif; ?>
      <label class="field"><span><?= $curFile ? 'อัปโหลดเวอร์ชันใหม่ (ไม่บังคับ)' : 'เลือกไฟล์' ?></span>
        <input type="file" name="file" accept="<?= e('.' . implode(',.', $cfg['allowed_files'])) ?>">
        <small>รองรับ <?= e(implode(', ', $cfg['allowed_files'])) ?> · ไม่เกิน <?= (int) $cfg['max_file_mb'] ?> MB · ไฟล์ที่มี Macro (xlsm, xls, docm) จะถูกตรวจละเอียดก่อนวางขาย</small><?= $err('file') ?></label>
    </fieldset>

    <fieldset class="card">
      <legend>รูปตัวอย่าง</legend>
      <?php if ($images): ?>
        <div class="img-manage">
          <?php foreach ($images as $img): ?>
            <label><img src="<?= e(url($img['url'])) ?>" alt=""><span class="check small"><input type="checkbox" name="delete_images[]" value="<?= (int) $img['id'] ?>"> ลบ</span></label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <label class="field"><span>เพิ่มรูป (ภาพหน้าจอของไฟล์)</span>
        <input type="file" name="images[]" accept=".jpg,.jpeg,.png,.webp" multiple>
        <small>JPG, PNG, WEBP · ไม่เกิน <?= (int) $cfg['max_image_mb'] ?> MB ต่อรูป · สูงสุด <?= (int) $cfg['max_images'] ?> รูป · อย่าให้เห็นข้อมูลลูกค้าจริงในภาพ</small><?= $err('images') ?></label>
    </fieldset>

    <div class="form-actions">
      <?php if (!$existing || $existing['status'] !== 'approved'): ?>
        <button class="btn btn-ghost" name="action" value="draft">บันทึกร่าง</button>
      <?php else: ?>
        <a class="btn btn-ghost" href="<?= e(url('account/products.php')) ?>">ยกเลิก</a>
      <?php endif; ?>
      <button class="btn btn-primary" name="action" value="submit"><?= $existing && $existing['status'] === 'approved' ? 'บันทึกและส่งตรวจใหม่' : 'ส่งให้ทีมงานตรวจสอบ' ?></button>
    </div>
  </form>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
