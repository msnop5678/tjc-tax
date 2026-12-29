<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// แอดมิน: รายละเอียดสินค้า 1 รายการ — ไฟล์ทุกเวอร์ชัน, ผู้ซื้อ, ยอดขาย/คืนเงิน, ประวัติสถานะ และคำสั่งจัดการ
$me = Auth::requireAdmin('products_review', 'products_manage');
$pdo = Database::pdo();

if (is_post()) {
    verify_csrf();
    Auth::requirePerm($me, 'products_manage');
    $id = (int) input('id');
    $act = input('action');
    $back = safe_next(input('back'), 'admin/product.php?id=' . $id);
    $err = Shop::adminModerate($id, (int) $me['id'], $act, input('reason'));
    if ($err) {
        flash('error', $err);
    } else {
        Notify::productModerated($id, $act, trim(preg_replace('/\s+/u', ' ', input('reason'))));
        flash('success', Shop::ADMIN_ACTIONS[$act][0] . 'แล้ว');
    }
    redirect($back);
}

$p = Shop::find((int) input('id'));
if (!$p) not_found();
$pid = (int) $p['id'];
$q = function (string $sql) use ($pdo, $pid): array { $s = $pdo->prepare($sql); $s->execute([$pid]); return $s->fetchAll(); };

$seller = $q('SELECT u.id, u.display_name, u.email, u.role, s.legal_name, s.verified FROM products p JOIN users u ON u.id = p.seller_id
              LEFT JOIN seller_accounts s ON s.user_id = u.id WHERE p.id = ?')[0];
$files = $q('SELECT * FROM product_files WHERE product_id = ? ORDER BY version DESC');
$images = existing_images(Shop::images($pid));
$money = $q("SELECT
        COALESCE(SUM(o.status = 'paid'), 0) n_paid, COALESCE(SUM(IF(o.status = 'paid', i.price_satang, 0)), 0) gross,
        COALESCE(SUM(IF(o.status = 'paid', i.commission_satang, 0)), 0) fee, COALESCE(SUM(IF(o.status = 'paid', i.seller_net_satang, 0)), 0) net,
        COALESCE(SUM(o.status = 'refunded'), 0) n_refund, COALESCE(SUM(IF(o.status = 'refunded', i.price_satang, 0)), 0) refunded
    FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.product_id = ?")[0];
$buyers = $q("SELECT o.id order_id, o.order_no, o.status, o.paid_at, o.created_at, i.price_satang, u.id buyer_id, u.display_name, u.email,
        e.download_count, e.max_downloads, e.last_download
    FROM order_items i JOIN orders o ON o.id = i.order_id JOIN users u ON u.id = o.buyer_id
    LEFT JOIN entitlements e ON e.order_item_id = i.id
    WHERE i.product_id = ? AND o.status IN ('paid', 'refunded') ORDER BY o.id DESC LIMIT 200");
$events = Shop::events($pid);
$orderTh = ['paid' => 'ชำระแล้ว', 'refunded' => 'คืนเงินแล้ว'];
$dash = '<span class="muted">—</span>';
$size = fn($b) => $b === null ? '-' : ($b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(max(1, $b / 1024)) . ' KB');

$pageTitle = 'สินค้า: ' . $p['title'];
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<p><a class="pill-link is-back" href="<?= e(url('admin/products.php')) ?>">สินค้าทั้งหมด</a></p>
<div class="adm-head is-title"><?= $admTitleIcon() ?><div>
  <h2><?= e($p['title']) ?> <span class="badge status-<?= e($p['status']) ?>"><?= e(Shop::STATUS_LABELS[$p['status']] ?? $p['status']) ?></span></h2>
  <p>รหัสสินค้า #<?= $pid ?> · <?= e($p['category_name'] ?? 'ไม่มีหมวด') ?> · <?= e(Shop::baht($p['price_satang'])) ?> · สร้างเมื่อ <?= e(thai_date($p['created_at'])) ?></p>
</div><a class="pill-link is-out" href="<?= e(url('product.php?slug=' . rawurlencode($p['slug']))) ?>" target="_blank">ดูหน้าร้าน</a></div>

<?php if ($p['reject_reason'] && in_array($p['status'], ['rejected', 'suspended'], true)): ?>
  <div class="alert alert-error">เหตุผลล่าสุด: <?= e($p['reject_reason']) ?></div>
<?php endif; ?>

<section class="card pa-card">
  <h3>จัดการสินค้า</h3>
  <?php $pa = $p; $paBack = url('admin/product.php?id=' . $pid); require APP_ROOT . '/src/views/admin_product_actions.php'; ?>
</section>

<div class="dash-stats uv-stats">
  <div class="dash-stat"><span class="ds-label">ขายได้ (บาท)</span><span class="ds-num"><?= number_format($money['gross'] / 100) ?></span><span class="ds-sub"><?= (int) $money['n_paid'] ?> รายการ</span></div>
  <div class="dash-stat"><span class="ds-label">ค่าธรรมเนียมเว็บ</span><span class="ds-num"><?= number_format($money['fee'] / 100) ?></span><span class="ds-sub">ผู้ขายได้ ฿<?= number_format($money['net'] / 100, 2) ?></span></div>
  <div class="dash-stat"><span class="ds-label">คืนเงิน (บาท)</span><span class="ds-num"><?= number_format($money['refunded'] / 100) ?></span><span class="ds-sub"><?= (int) $money['n_refund'] ?> รายการ</span></div>
  <div class="dash-stat"><span class="ds-label">รีวิว</span><span class="ds-num"><?= (int) $p['rating_count'] ? number_format((float) $p['rating_avg'], 1) : '-' ?></span><span class="ds-sub"><?= (int) $p['rating_count'] ?> รีวิว</span></div>
</div>

<div class="uv-grid">
  <section class="card uv-card">
    <h3>ข้อมูลสินค้า</h3>
    <div class="pa-thumbs"><?php if (!$images): ?><span class="pf-thumb" role="img" aria-label="ไม่มีรูปตัวอย่าง"><?= e(strtoupper(trim(explode(',', $p['file_types'] ?: 'FILE')[0]))) ?></span><?php endif; foreach ($images as $im): ?><a href="<?= e(url($im['url'])) ?>" target="_blank"><img src="<?= e(url($im['url'])) ?>" alt="รูปตัวอย่าง" loading="lazy"></a><?php endforeach; ?></div>
    <dl class="uv-dl">
      <dt>ผู้ขาย</dt><dd><a class="pill-link" href="<?= e(url('admin/user.php?id=' . (int) $seller['id'])) ?>"><?= e($seller['display_name']) ?></a>
        <?= $seller['role'] === 'admin' ? '<span class="role-chip role-admin">เว็บ</span>' : '' ?>
        <div class="muted small"><?= e(Auth::loginName($seller['email'])) ?><?= $seller['legal_name'] ? ' · ' . e($seller['legal_name']) . ($seller['verified'] ? ' (ตรวจแล้ว)' : ' (ยังไม่ตรวจ)') : '' ?></div></dd>
      <dt>สิทธิ์การใช้งาน</dt><dd><?= e(Shop::LICENSE_LABELS[$p['license_type']] ?? $p['license_type']) ?></dd>
      <dt>ชนิดไฟล์</dt><dd><?= e(strtoupper((string) $p['file_types']) ?: '-') ?><?= $p['has_macro'] ? ' <span class="badge status-pending">มี Macro</span>' : '' ?></dd>
      <dt>ส่งตรวจ / อนุมัติ</dt><dd><?= $p['submitted_at'] ? e(thai_date($p['submitted_at'])) : $dash ?> / <?= $p['approved_at'] ? e(thai_date($p['approved_at'])) : $dash ?></dd>
      <dt>แก้ไขล่าสุด</dt><dd><?= e(thai_date($p['updated_at'])) ?></dd>
    </dl>
  </section>
  <section class="card uv-card">
    <h3>รายละเอียด</h3>
    <div class="pa-desc"><?= nl2br(e((string) $p['description'])) ?></div>
  </section>
</div>

<h3 class="uv-h">ไฟล์ทุกเวอร์ชัน</h3>
<?php if (!$files): ?><p class="muted">ยังไม่มีไฟล์</p><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>เวอร์ชัน</th><th>ชื่อไฟล์</th><th class="num">ขนาด</th><th>สแกน</th><th>SHA-256</th><th>อัปโหลด</th><th></th></tr></thead>
  <tbody><?php foreach ($files as $i => $f): ?>
    <tr><td>v<?= (int) $f['version'] ?><?= $i === 0 ? ' <span class="badge live">ล่าสุด</span>' : '' ?> <span class="badge status-<?= $f['approved_at'] ? 'approved' : 'pending' ?>"><?= $f['approved_at'] ? 'ผ่านแล้ว' : 'ยังไม่ผ่าน' ?></span></td>
      <td><?= e($f['file_name']) ?></td><td class="num"><?= e($size($f['size_bytes'] === null ? null : (int) $f['size_bytes'])) ?></td>
      <td><span class="badge status-<?= $f['scan_status'] === 'infected' ? 'rejected' : ($f['scan_status'] === 'clean' ? 'approved' : 'pending') ?>" title="<?= e(trim(($f['scan_detail'] ?? '') . ($f['scanned_at'] ? ' · สแกนเมื่อ ' . thai_date($f['scanned_at']) : ''), ' ·')) ?>"><?= e(Scanner::STATUS_TH[$f['scan_status']] ?? $f['scan_status']) ?></span>
        <?php if ($f['scan_status'] === 'infected' && $f['scan_detail']): ?><div class="small"><?= e($f['scan_detail']) ?></div><?php endif; ?></td>
      <td class="mono small" title="<?= e((string) $f['sha256']) ?>"><?= e(substr((string) $f['sha256'], 0, 12)) ?: '-' ?></td>
      <td class="small"><?= e(thai_date($f['created_at'])) ?></td>
      <td><a class="btn btn-sm btn-outline" href="<?= e(url('download.php?product=' . $pid . '&file=' . (int) $f['id'])) ?>">ดาวน์โหลด</a></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<h3 class="uv-h">ผู้ซื้อ <span class="muted small">(<?= count($buyers) ?>)</span></h3>
<?php if (!$buyers): ?><p class="muted">ยังไม่มีผู้ซื้อ</p><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>ผู้ซื้อ</th><th>คำสั่งซื้อ</th><th class="num">ราคา</th><th>สถานะ</th><th class="num">ดาวน์โหลด</th><th>ดาวน์โหลดล่าสุด</th></tr></thead>
  <tbody><?php foreach ($buyers as $b): ?>
    <tr><td><a class="pill-link" href="<?= e(url('admin/user.php?id=' . (int) $b['buyer_id'])) ?>"><?= e($b['display_name']) ?></a><div class="muted small"><?= e(Auth::loginName($b['email'])) ?></div></td>
      <td class="mono small"><?= e($b['order_no']) ?><div class="muted"><?= e(thai_date($b['paid_at'] ?? $b['created_at'])) ?></div></td>
      <td class="num"><?= e(Shop::baht($b['price_satang'])) ?></td>
      <td><span class="badge status-<?= e($b['status']) ?>"><?= e($orderTh[$b['status']] ?? $b['status']) ?></span></td>
      <td class="num"><?= $b['download_count'] === null ? '-' : (int) $b['download_count'] . '/' . (int) $b['max_downloads'] ?></td>
      <td class="small"><?= $b['last_download'] ? e(thai_date($b['last_download'])) : $dash ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<h3 class="uv-h">ประวัติการเปลี่ยนสถานะ</h3>
<?php if (!$events): ?><p class="muted">ยังไม่มีประวัติ (เริ่มบันทึกตั้งแต่เปิดใช้ระบบนี้)</p><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>เวลา</th><th>ผู้ทำ</th><th>การกระทำ</th><th>สถานะ</th><th>เหตุผล</th></tr></thead>
  <tbody><?php foreach ($events as $ev): ?>
    <tr><td class="small nowrap"><?= e(thai_date($ev['created_at'])) ?> <?= e(date('H:i', strtotime($ev['created_at']))) ?></td>
      <td><?= $ev['actor_name'] !== null ? e($ev['actor_name']) : '<span class="muted">ระบบ</span>' ?><?= $ev['actor_role'] === 'admin' ? ' <span class="role-chip role-admin">แอดมิน</span>' : '' ?></td>
      <td><?= e(Shop::EVENT_LABELS[$ev['action']] ?? $ev['action']) ?></td>
      <td class="small nowrap"><?= e(Shop::STATUS_LABELS[$ev['from_status']] ?? '—') ?> → <?= e(Shop::STATUS_LABELS[$ev['to_status']] ?? '—') ?></td>
      <td class="small"><?= $ev['note'] !== null ? e($ev['note']) : $dash ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
