<?php
/** @var int $code  ใช้ผ่าน error_page() เท่านั้น */
$is404 = $code === 404;
$pageTitle = $is404 ? 'ไม่พบหน้าที่ต้องการ' : 'ระบบขัดข้องชั่วคราว';
try {
    require APP_ROOT . '/src/views/layout_top.php';   // อาจล้มถ้า DB ล่ม → ใช้หน้าแบบเรียบแทน
} catch (Throwable $ex) {
    while (ob_get_level()) ob_end_clean();
    echo '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($pageTitle) . '</title>'
       . stylesheets() . '</head><body><main>';
    $plain = true;
}
$sheet = '<rect x="1" y="1" width="78" height="98" rx="8" fill="#fff" stroke="#c8dfef" stroke-width="1.5"/><rect x="12" y="14" width="40" height="7" rx="3.5" fill="#b9e5f5"/>'
       . '<path d="M12 34h56M12 46h56M12 58h36" stroke="#dcf0fb" stroke-width="5" stroke-linecap="round"/>';
?>
<div class="container error-page">
  <div class="err-art" aria-hidden="true">
    <svg class="err-sheet err-sheet-1" viewBox="0 0 80 100"><?= $sheet ?><path d="M14 86l14-12 12 7 24-15" fill="none" stroke="#087fc4" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <svg class="err-sheet err-sheet-2" viewBox="0 0 80 100"><?= $sheet ?><path d="M18 86v-8M32 86V72M46 86v-10M60 86V68" stroke="#55c7f3" stroke-width="7" stroke-linecap="round"/></svg>
    <?php if ($is404): ?>
      <span class="err-digit">4</span>
      <svg class="err-lens" viewBox="0 0 200 200">
        <defs>
          <linearGradient id="err-ring" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#55c7f3"/><stop offset="1" stop-color="#056aa8"/></linearGradient>
          <linearGradient id="err-glass" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff"/><stop offset="1" stop-color="#d3efff"/></linearGradient>
        </defs>
        <path d="M143 143l40 40" stroke="#073d70" stroke-width="22" stroke-linecap="round"/>
        <circle cx="90" cy="90" r="70" fill="url(#err-glass)" stroke="url(#err-ring)" stroke-width="18"/>
        <path d="M72 74c1-12 9-19 20-19 12 0 20 8 20 18 0 14-19 15-19 29" fill="none" stroke="#087fc4" stroke-width="10" stroke-linecap="round"/>
        <circle cx="93" cy="121" r="6.5" fill="#087fc4"/>
        <path d="M40 76c5-17 16-28 31-33" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round"/>
      </svg>
      <span class="err-digit">4</span>
    <?php else: ?>
      <span class="err-digit"><?= $code ?></span>
    <?php endif; ?>
  </div>

  <h1><?= e($pageTitle) ?></h1>
  <?php if ($is404): ?>
    <p class="err-lead">ลิงก์อาจไม่ถูกต้อง หรือหน้านี้ถูกย้ายหรือลบไปแล้ว</p>
  <?php else: ?>
    <p class="err-lead">ขออภัย เกิดข้อผิดพลาดที่ฝั่งเรา ทีมงานได้รับแจ้งแล้ว กรุณาลองใหม่อีกครั้งในอีกสักครู่</p>
    <?php if (!empty($GLOBALS['error_ref'])): ?><p class="muted small">รหัสอ้างอิง: <code><?= e($GLOBALS['error_ref']) ?></code> (แจ้งรหัสนี้เมื่อติดต่อเรา)</p><?php endif; ?>
  <?php endif; ?>
  <div class="err-actions">
    <a class="btn btn-primary" href="<?= e(url('')) ?>">กลับหน้าแรก</a>
    <a class="btn btn-ghost" href="<?= e(url('contact.php')) ?>">ติดต่อทีมงาน</a>
  </div>

  <?php if ($is404): ?>
    <nav class="err-links" aria-label="หน้าที่คนใช้บ่อย">
      <?php foreach ([
          ['tax-calculator.php', 'คำนวณภาษี', 'วางแผนลดหย่อนฟรี', '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 12h.01M12 12h.01M16 12h.01M8 16h.01M12 16h4"/>'],
          ['accountants.php', 'หานักบัญชี', 'สำนักงานบัญชีทั่วประเทศ', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 5a3.5 3.5 0 0 1 0 6.5M18 14.5c2.1.8 3.5 2.8 3.5 5.5"/>'],
          ['shop.php', 'ร้านไฟล์บัญชี', 'Template Excel พร้อมใช้', '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9.5h18M3 15h18M9 4v16"/>'],
      ] as [$href, $label, $note, $path]): ?>
        <a href="<?= e(url($href)) ?>">
          <span class="err-ico"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $path ?></svg></span>
          <span><strong><?= e($label) ?></strong><small><?= e($note) ?></small></span>
        </a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
</div>
<?php
if (!empty($plain)) { echo '</main></body></html>'; return; }
require APP_ROOT . '/src/views/layout_bottom.php';
