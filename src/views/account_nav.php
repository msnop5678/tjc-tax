<?php
/** แถบเมนูด้านซ้ายของหน้า "บัญชีของฉัน" (ทุกหน้าใน /account) @var array $me */
$accPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($accPage === 'product-edit.php') $accPage = 'products.php';
$accSide = Auth::side($me);
$accHasOffice = (bool) Accountants::findByUser((int) $me['id']);

$accIcons = [
    'index.php'     => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    'purchases.php' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M12 11v6M9 14l3 3 3-3"/>',
    'provider.php'  => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2.5"/><path d="M5.5 17c.6-1.8 2-2.7 3.5-2.7s2.9.9 3.5 2.7M15 10h3M15 13h3"/>',
    'profile.php'   => '<path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/>',
    'leads.php'     => '<path d="M4 5h16v11H8l-4 4z"/>',
    'consultations.php' => '<path d="M12 21a9 9 0 1 0-9-9 9 9 0 0 0 9 9z"/><path d="M12 7v5l3 2"/>',
    'products.php'  => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/>',
    'sales.php'     => '<path d="M4 19V5M4 19h16M8 15l4-4 3 3 5-6"/>',
    'payouts.php'   => '<rect x="2" y="6" width="20" height="13" rx="2"/><path d="M2 10h20M6 15h4"/>',
    'seller.php'    => '<path d="M3 10l9-6 9 6M5 10v9M19 10v9M9 10v9M15 10v9M3 21h18"/>',
    'name.php'      => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
    'password.php'  => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    'security.php'  => '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M10 18h4M9.5 10l2 2 3.5-4"/>',
    'email.php'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    'data.php'      => '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M12 9v5M9.5 11.5L12 14l2.5-2.5"/>',
];

// เมนูแบ่งกลุ่มตามฝั่งผู้ใช้ (ลูกค้า / นักบัญชี / แอดมิน)
$accGroups = ['บัญชีของฉัน' => ['index.php' => 'ภาพรวม', 'purchases.php' => 'ไฟล์ที่ซื้อ']];
if ($accSide === 'customer') {
    $accGroups['การปรึกษาของฉัน'] = ['consultations.php' => 'นัดปรึกษาด่วน'];
    $accGroups['สำหรับนักบัญชี'] = ['provider.php' => 'สมัครเป็นผู้ให้บริการ'];
} else {
    if ($accSide === 'accountant' || $accHasOffice) {
        $accGroups['งานของฉัน'] = [];
        if ($accSide === 'accountant') $accGroups['งานของฉัน']['provider.php'] = 'ข้อมูลผู้ให้บริการ';
        $accGroups['งานของฉัน']['profile.php'] = $accHasOffice ? 'โปรไฟล์ในทำเนียบ' : 'ลงโปรไฟล์ในทำเนียบ';
        if ($accHasOffice) $accGroups['งานของฉัน']['leads.php'] = 'คำขอติดต่อ';
        if ($accHasOffice) $accGroups['งานของฉัน']['consultations.php'] = 'ปรึกษาด่วน & นัดหมาย';
    }
    $accGroups['ร้านไฟล์'] = ['products.php' => $accSide === 'admin' ? 'สินค้าของเว็บ' : 'สินค้าของฉัน'];
    if ($accSide === 'accountant') {
        $accGroups['ร้านไฟล์'] += ['sales.php' => 'รายการขาย', 'payouts.php' => 'การโอนรายได้', 'seller.php' => 'บัญชีรับเงิน'];
    }
}
if ($accSide !== 'customer' && !$accHasOffice) $accGroups['บัญชีของฉัน']['consultations.php'] = 'นัดปรึกษาด่วน';   // จองในฐานะลูกค้าได้แม้ไม่มีสำนักงาน
$accGroups['ตั้งค่าบัญชี'] = ['name.php' => 'โปรไฟล์', 'email.php' => Auth::hasEmail($me['email']) ? 'อีเมล' : 'เพิ่มอีเมล', 'password.php' => 'รหัสผ่าน', 'security.php' => 'ยืนยันตัวตน 2 ขั้น', 'data.php' => 'ข้อมูลส่วนตัว'];
// สถานะสั้น ๆ ท้ายเมนูตั้งค่า (เห็นปัญหาได้โดยไม่ต้องเปิดหน้า)
$accHints = [
    'email.php'    => !Auth::hasEmail($me['email']) ? ['ยังไม่มี', 'warn'] : ($me['email_verified_at'] ? ['ยืนยันแล้ว', 'ok'] : ['ยังไม่ยืนยัน', 'warn']),
    'security.php' => TwoFactor::activeFor($me) ? ['เปิด', 'ok'] : ['ปิดอยู่', 'warn'],
];
?>
<aside class="acc-side">
  <div class="acc-side-user">
    <?= avatar_html($me, 'acc-side-avatar') ?>
    <div class="acc-side-who">
      <strong><?= e($me['display_name']) ?></strong>
    </div>
  </div>
  <?php
  $sideCur = 'บัญชีของฉัน'; $sideAlert = 0;
  foreach ($accGroups as $accLinks) if (isset($accLinks[$accPage])) $sideCur = $accLinks[$accPage];
  require __DIR__ . '/side_menu_toggle.php';
  ?>
  <nav class="account-nav" aria-label="เมนูบัญชีของฉัน">
    <?php /* ตัวแปรขึ้นต้น acc ทั้งหมด: ไฟล์นี้ถูก include ในขอบเขตเดียวกับหน้า ห้ามทับตัวแปรของหน้า */ ?>
    <?php foreach ($accGroups as $accGroup => $accLinks): ?>
      <div class="acc-nav-group">
        <span class="acc-nav-title"><?= e($accGroup) ?></span>
        <?php foreach ($accLinks as $accFile => $accLabel): ?>
          <a href="<?= e(url('account/' . ($accFile === 'index.php' ? '' : $accFile))) ?>" class="<?= $accPage === $accFile ? 'active' : '' ?>"<?= $accPage === $accFile ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $accIcons[$accFile] ?></svg><?= e($accLabel) ?><?php if (isset($accHints[$accFile])): ?><span class="acc-nav-hint is-<?= $accHints[$accFile][1] ?>"><?= e($accHints[$accFile][0]) ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <?php if (Team::isStaff($me)): ?>
      <div class="acc-nav-group">
        <span class="acc-nav-title">ทีมงาน</span>
        <a href="<?= e(url('admin/')) ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>หลังบ้าน</a>
      </div>
    <?php endif; ?>
  </nav>
</aside>
<?php require __DIR__ . '/side_nav_scroll.php'; ?>
