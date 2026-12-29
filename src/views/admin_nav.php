<?php
/** แถบเมนูด้านซ้ายของหน้าแอดมิน (ทุกหน้าใน /admin) — ตัวแปรขึ้นต้น adm ทั้งหมด ห้ามทับตัวแปรของหน้า @var array $me */
// เมนูที่ไฮไลต์: ดูจากโฟลเดอร์/ไฟล์ของหน้า (admin/products.php กับ account/products.php ชื่อซ้ำกัน)
$admPage = basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) . '/' . basename($_SERVER['SCRIPT_NAME'] ?? '');
$admByPage = [
    'admin/payouts.php' => 'payouts', 'admin/positions.php' => 'positions', 'admin/messages.php' => 'messages', 'admin/audit.php' => 'audit', 'admin/team.php' => 'team', 'account/security.php' => 'security','admin/users.php' => 'users', 'admin/user.php' => 'users',
    'admin/products.php' => 'allproducts', 'admin/product.php' => 'allproducts', 'account/products.php' => 'shop', 'account/product-edit.php' => 'shop',
    'account/name.php' => 'name', 'account/email.php' => 'email', 'account/password.php' => 'password', 'account/purchases.php' => 'purchases',
];
$admTab = $admByPage[$admPage] ?? (in_array($_GET['tab'] ?? '', ['products', 'sellers', 'accountants', 'orders', 'emails'], true) ? $_GET['tab'] : 'overview');
$admCounts = Database::pdo()->query("SELECT
    (SELECT COUNT(*) FROM products WHERE status = 'pending') products,
    (SELECT COUNT(*) FROM payment_attempts WHERE status = 'duplicate') orders,
    (SELECT COUNT(*) FROM email_outbox WHERE status = 'failed') emails,
    (SELECT COUNT(*) FROM contact_messages WHERE status = 'new') messages,
    (SELECT COUNT(*) FROM seller_accounts WHERE verified = 0) sellers,
    (SELECT COUNT(*) FROM accountant_profiles WHERE is_verified = 0 AND (COALESCE(license_cpa, '') <> '' OR COALESCE(license_ta, '') <> '')) accountants")->fetch();
$admCounts['orders'] += count(array_unique(array_column(Shop::repeatPurchases(), 'order_id')));
$admIcons = [
    'products'    => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 14l2 2 4-4"/>',
    'sellers'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14c2 .8 3 2.8 3 6"/>',
    'accountants' => '<path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/>',
    'orders'      => '<path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L20 8H6.2"/><circle cx="9.5" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/>',
    'payouts'     => '<rect x="2" y="6" width="20" height="13" rx="2"/><path d="M2 10h20M6 15h4"/>',
    'messages'    => '<path d="M4 5h16v11H8l-4 4z"/><path d="M8 9h8M8 12h5"/>',
    'emails'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    'positions'   => '<path d="M4 6h11M4 12h11M4 18h7"/><path d="M18 15v6M15 18h6"/>',
    'overview'    => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    'name'        => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
    'email'       => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    'password'    => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    'purchases'   => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M12 11v6M9 14l3 3 3-3"/>',
    'users'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
    'allproducts' => '<path d="M3 7l9-4 9 4-9 4z"/><path d="M3 12l9 4 9-4M3 17l9 4 9-4"/>',
    'audit'       => '<path d="M6 3h12v18H6z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
    'security'    => '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M10 18h4M9.5 10l2 2 3.5-4"/>',
    'team'        => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M17 11l1.5 1.5L22 9"/>',
    'shop'        => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/>',
];
// [ชื่อ, ลิงก์, จำนวนงานค้าง, สีตัวเลข (แดง = ต้องรีบจัดการ)]
$admGroups = [
    'ข้อมูลทั้งหมด' => [
        'overview'    => ['ภาพรวมทั้งระบบ', 'admin/', 0, false],
        'users'       => ['ผู้ใช้ทั้งหมด', 'admin/users.php', 0, false],
        'allproducts' => ['สินค้าทั้งหมด', 'admin/products.php', 0, false],
    ],
    'งานรอตรวจ' => [
        'products'    => ['สินค้ารอตรวจ', 'admin/?tab=products', (int) $admCounts['products'], false],
        'sellers'     => ['ผู้ขาย / บัญชีรับเงิน', 'admin/?tab=sellers', (int) $admCounts['sellers'], false],
        // ตัวเลข = สำนักงานที่กรอกเลขใบอนุญาตแล้วรอตรวจ (ป้าย CPA/TA ยังไม่แสดงจนกว่าจะยืนยัน)
        'accountants' => ['สำนักงานบัญชี', 'admin/?tab=accountants', (int) $admCounts['accountants'], false],
        'positions'   => ['ตำแหน่งงานบัญชี', 'admin/positions.php', 0, false],
    ],
    'การเงิน' => [
        'orders'  => ['คำสั่งซื้อ', 'admin/?tab=orders', (int) $admCounts['orders'], true],
        'payouts' => ['โอนรายได้ผู้ขาย', 'admin/payouts.php', 0, false],
    ],
    'ระบบ' => [
        'messages' => ['ข้อความติดต่อ', 'admin/messages.php', (int) $admCounts['messages'], true],
        'emails' => ['อีเมล', 'admin/?tab=emails', (int) $admCounts['emails'], true],
        'shop'   => ['สินค้าของเว็บ', 'account/products.php', 0, false],
        'team'   => ['ทีมงานและสิทธิ์', 'admin/team.php', 0, false],
        'audit'  => ['บันทึกการกระทำแอดมิน', 'admin/audit.php', 0, false],
    ],
    'บัญชีของฉัน' => [
        'purchases' => ['ไฟล์ที่ซื้อ', 'account/purchases.php', 0, false],
        'name'      => ['ชื่อที่แสดง', 'account/name.php', 0, false],
        'email'     => ['เปลี่ยนอีเมล', 'account/email.php', 0, false],
        'password'  => ['เปลี่ยนรหัสผ่าน', 'account/password.php', 0, false],
        'security'  => ['ยืนยันตัวตน 2 ขั้น', 'account/security.php', TwoFactor::activeFor($me) ? 0 : 1, true],
    ],
];
// ซ่อนเมนูที่ไม่มีสิทธิ์ (เจ้าของระบบเห็นทุกเมนู) — สินค้าของเว็บ = เจ้าของระบบเท่านั้น
$admPerm = ['users' => 'users_view', 'allproducts' => 'products_manage', 'products' => 'products_review', 'sellers' => 'sellers_verify', 'accountants' => 'offices_verify',
    'positions' => 'positions', 'orders' => 'orders_view', 'payouts' => 'payouts', 'messages' => 'messages', 'emails' => 'emails', 'audit' => 'audit', 'team' => 'team'];
$admOwner = Team::isOwner($me);
foreach ($admGroups as $admG => $admLinks) {
    foreach ($admLinks as $admKey => $admL) {
        if ($admKey === 'shop' ? !$admOwner : (isset($admPerm[$admKey]) && !Team::can($me, $admPerm[$admKey]))) unset($admGroups[$admG][$admKey]);
    }
    if (!$admGroups[$admG]) unset($admGroups[$admG]);
}
// ไอคอนของหน้าปัจจุบัน สำหรับหัวข้อหน้า (.adm-head.is-title)
$admTitleIcon = fn() => '<span class="adm-title-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . ($admIcons[$admTab] ?? $admIcons['overview']) . '</svg></span>';
?>
<aside class="acc-side adm-side">
  <div class="acc-side-user">
    <span class="acc-side-avatar adm-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/></svg></span>
    <div class="acc-side-who">
      <strong>หลังบ้าน</strong>
      <span class="muted small"><?= e(str_limit($me['display_name'], 22)) ?> · <?= $admOwner ? 'เจ้าของระบบ' : 'ทีมงาน' ?></span>
    </div>
  </div>
  <?php
  $sideCur = 'เมนูหลังบ้าน'; $sideAlert = 0;
  foreach ($admGroups as $admLinks) foreach ($admLinks as $admKey => $admL) {
      if ($admTab === $admKey) $sideCur = $admL[0];
      if ($admL[3]) $sideAlert += $admL[2];
  }
  require __DIR__ . '/side_menu_toggle.php';
  ?>
  <nav class="account-nav" aria-label="เมนูผู้ดูแลระบบ">
    <?php foreach ($admGroups as $admGroup => $admLinks): ?>
      <div class="acc-nav-group">
        <span class="acc-nav-title"><?= e($admGroup) ?></span>
        <?php foreach ($admLinks as $admKey => [$admLabel, $admHref, $admN, $admAlert]): ?>
          <a href="<?= e(url($admHref)) ?>" class="<?= $admTab === $admKey ? 'active' : '' ?>"<?= $admTab === $admKey ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $admIcons[$admKey] ?></svg><?= e($admLabel) ?>
            <?php if ($admN): ?><span class="nav-count <?= $admAlert ? 'is-alert' : '' ?>"><?= $admN ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </nav>
</aside>
<?php require __DIR__ . '/side_nav_scroll.php'; ?>
