<?php
/** @var int $code  ใช้ผ่าน error_page() เท่านั้น */
$is404 = $code === 404;
$pageTitle = $is404 ? 'ไม่พบหน้าที่ต้องการ' : 'ระบบขัดข้องชั่วคราว';
try {
    require APP_ROOT . '/src/views/layout_top.php';   // อาจล้มถ้า DB ล่ม → ใช้หน้าแบบเรียบแทน
} catch (Throwable $ex) {
    while (ob_get_level()) ob_end_clean();
    echo '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($pageTitle) . '</title>'
       . '<link rel="stylesheet" href="' . e(asset('css/style.css')) . '"></head><body><main>';
    $plain = true;
}
?>
<div class="container narrow error-page">
  <div class="card center">
    <p class="error-code"><?= $code ?></p>
    <h1><?= e($pageTitle) ?></h1>
    <?php if ($is404): ?>
      <p class="muted">ลิงก์อาจไม่ถูกต้อง หรือหน้านี้ถูกย้ายหรือลบไปแล้ว</p>
    <?php else: ?>
      <p class="muted">ขออภัย เกิดข้อผิดพลาดที่ฝั่งเรา ทีมงานได้รับแจ้งแล้ว กรุณาลองใหม่อีกครั้งในอีกสักครู่</p>
      <?php if (!empty($GLOBALS['error_ref'])): ?><p class="muted small">รหัสอ้างอิง: <code><?= e($GLOBALS['error_ref']) ?></code> (แจ้งรหัสนี้เมื่อติดต่อเรา)</p><?php endif; ?>
    <?php endif; ?>
    <p>
      <a class="btn btn-primary" href="<?= e(url('')) ?>">กลับหน้าแรก</a>
      <a class="btn btn-ghost" href="<?= e(url('tax-calculator.php')) ?>">คำนวณภาษี</a>
      <a class="btn btn-ghost" href="<?= e(url('accountants.php')) ?>">หานักบัญชี</a>
    </p>
  </div>
</div>
<?php
if (!empty($plain)) { echo '</main></body></html>'; return; }
require APP_ROOT . '/src/views/layout_bottom.php';
