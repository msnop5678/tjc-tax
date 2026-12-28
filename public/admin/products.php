<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// แอดมิน: สินค้าทั้งหมดทุกสถานะ — ค้นหา กรอง เรียงลำดับ และจัดการ (ระงับ / ตีกลับ / เปิดขาย) ได้จากแต่ละแถว
$me = Auth::requireAdmin('products_manage');
$pdo = Database::pdo();

$categories = Shop::categories();
$catIds = array_map('intval', array_column($categories, 'id'));
$flt = [
    'q'        => str_limit(input('q'), 100),
    'status'   => isset(Shop::STATUS_LABELS[input('status')]) ? input('status') : '',
    'category' => in_array((int) input('category'), $catIds, true) ? (string) (int) input('category') : '',
    'price'    => in_array(input('price'), ['free', 'paid'], true) ? input('price') : '',
    'owner'    => in_array(input('owner'), ['web', 'seller'], true) ? input('owner') : '',
    'from'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', input('from')) && strtotime(input('from')) ? input('from') : '',
    'to'       => preg_match('/^\d{4}-\d{2}-\d{2}$/', input('to')) && strtotime(input('to')) ? input('to') : '',
];
$sorts = [
    'updated'    => ['แก้ไขล่าสุด', 'p.updated_at DESC, p.id DESC'],
    'new'        => ['สร้างล่าสุด', 'p.created_at DESC, p.id DESC'],
    'sales'      => ['ขายได้มากสุด', 'p.sales_count DESC, p.id DESC'],
    'revenue'    => ['รายได้มากสุด', 'gross DESC, p.id DESC'],
    'price_desc' => ['ราคาสูง → ต่ำ', 'p.price_satang DESC, p.id DESC'],
    'price_asc'  => ['ราคาต่ำ → สูง', 'p.price_satang ASC, p.id DESC'],
    'title'      => ['ชื่อ ก → ฮ', 'p.title ASC, p.id ASC'],
];
$sort = isset($sorts[input('sort')]) ? input('sort') : 'updated';
$page = max(1, (int) input('page', '1'));
$per = 50;

// เงื่อนไขทุกตัว ยกเว้นสถานะ (ใช้นับจำนวนบนชิปสถานะให้ตรงกับตัวกรองอื่นที่เลือกอยู่)
$where = ['1=1'];
$args = [];
if ($flt['q'] !== '') {
    $like = '%' . addcslashes($flt['q'], '%_\\') . '%';
    $where[] = '(p.title LIKE ? OR u.display_name LIKE ? OR u.email LIKE ?' . (ctype_digit($flt['q']) ? ' OR p.id = ?' : '') . ')';
    array_push($args, $like, $like, $like);
    if (ctype_digit($flt['q'])) $args[] = (int) $flt['q'];
}
if ($flt['category'] !== '') { $where[] = 'p.category_id = ?'; $args[] = (int) $flt['category']; }
if ($flt['price'] === 'free') $where[] = 'p.price_satang = 0';
if ($flt['price'] === 'paid') $where[] = 'p.price_satang > 0';
if ($flt['owner'] === 'web') $where[] = "u.role = 'admin'";
if ($flt['owner'] === 'seller') $where[] = "u.role <> 'admin'";
if ($flt['from'] !== '') { $where[] = 'p.created_at >= ?'; $args[] = $flt['from'] . ' 00:00:00'; }
if ($flt['to'] !== '') { $where[] = 'p.created_at <= ?'; $args[] = $flt['to'] . ' 23:59:59'; }
$baseFrom = 'FROM products p JOIN users u ON u.id = p.seller_id LEFT JOIN categories c ON c.id = p.category_id WHERE ' . implode(' AND ', $where);

$st = $pdo->prepare("SELECT p.status, COUNT(*) $baseFrom GROUP BY p.status");
$st->execute($args);
$counts = $st->fetchAll(PDO::FETCH_KEY_PAIR);

$from = $baseFrom;
$listArgs = $args;
if ($flt['status'] !== '') { $from .= ' AND p.status = ?'; $listArgs[] = $flt['status']; }
$total = $flt['status'] !== '' ? (int) ($counts[$flt['status']] ?? 0) : array_sum(array_map('intval', $counts));
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$st = $pdo->prepare("SELECT p.*, c.name category_name, u.id seller_uid, u.display_name seller_name, u.role seller_role,
        (SELECT url FROM product_images i WHERE i.product_id = p.id ORDER BY sort_order, id LIMIT 1) cover,
        (SELECT COALESCE(SUM(i.price_satang), 0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.product_id = p.id AND o.status = 'paid') gross
    $from ORDER BY {$sorts[$sort][1]} LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($listArgs);
$rows = $st->fetchAll();

$state = $flt + ['sort' => $sort === 'updated' ? '' : $sort];
$link = fn(array $over) => url('admin/products.php') . '?' . http_build_query(array_filter($over + $state, fn($v) => $v !== '' && $v !== null));
$hasFilter = $flt['q'] . $flt['category'] . $flt['price'] . $flt['owner'] . $flt['from'] . $flt['to'] !== '';
$back = $_SERVER['REQUEST_URI'] ?? url('admin/products.php');

$pageTitle = 'สินค้าทั้งหมด';
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="adm-head is-title"><?= $admTitleIcon() ?><div>
  <h2>สินค้าทั้งหมด</h2>
  <p>รวมสินค้าที่ผู้ขายซ่อนหรือยังเป็นร่าง · กดชื่อสินค้าเพื่อดูไฟล์ ผู้ซื้อ และประวัติ</p>
</div></div>

<nav class="adm-subtabs live-tabs" aria-label="กรองตามสถานะ">
  <a href="<?= e($link(['status' => '', 'page' => ''])) ?>" <?= $flt['status'] === '' ? 'class="active" aria-current="page"' : '' ?>>ทั้งหมด <?= array_sum(array_map('intval', $counts)) ?></a>
  <?php foreach (Shop::STATUS_LABELS as $k => $label): ?>
    <a href="<?= e($link(['status' => $k, 'page' => ''])) ?>" <?= $flt['status'] === $k ? 'class="active" aria-current="page"' : '' ?>><?= e($label) ?> <?= (int) ($counts[$k] ?? 0) ?></a>
  <?php endforeach; ?>
</nav>
<form method="get" class="card pf-filters" id="live-search" action="<?= e(url('admin/products.php')) ?>">
  <input type="hidden" name="status" value="<?= e($flt['status']) ?>">
  <div class="pf-q"><input type="search" name="q" value="<?= e($flt['q']) ?>" placeholder="ชื่อสินค้า ผู้ขาย หรือรหัสสินค้า" aria-label="ค้นหาสินค้า"><button class="btn btn-primary btn-sm">ค้นหา</button></div>
  <select name="category" aria-label="หมวดหมู่">
    <option value="">ทุกหมวด</option>
    <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $flt['category'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
  </select>
  <select name="sort" aria-label="เรียงตาม">
    <?php foreach ($sorts as $k => [$label]): ?><option value="<?= $k === 'updated' ? '' : e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>>เรียง: <?= e($label) ?></option><?php endforeach; ?>
  </select>
  <select name="price" aria-label="ราคา">
    <option value="">ฟรีและเสียเงิน</option>
    <option value="free" <?= $flt['price'] === 'free' ? 'selected' : '' ?>>เฉพาะของฟรี</option>
    <option value="paid" <?= $flt['price'] === 'paid' ? 'selected' : '' ?>>เฉพาะเสียเงิน</option>
  </select>
  <select name="owner" aria-label="เจ้าของสินค้า">
    <option value="">ทุกผู้ขาย</option>
    <option value="web" <?= $flt['owner'] === 'web' ? 'selected' : '' ?>>สินค้าของเว็บ</option>
    <option value="seller" <?= $flt['owner'] === 'seller' ? 'selected' : '' ?>>สินค้าของผู้ขาย</option>
  </select>
  <label class="pf-date"><span>ตั้งแต่</span><input type="date" name="from" value="<?= e($flt['from']) ?>" aria-label="สร้างตั้งแต่วันที่"></label>
  <label class="pf-date"><span>ถึง</span><input type="date" name="to" value="<?= e($flt['to']) ?>" aria-label="สร้างถึงวันที่"></label>
</form>

<div class="live-info">
  <p class="muted small live-found" role="status">พบ <?= number_format($total) ?> รายการ<?= $pages > 1 ? ' · หน้า ' . $page . '/' . $pages : '' ?></p>
  <span class="live-clear"><?php if ($hasFilter || $sort !== 'updated'): ?><a class="btn btn-sm btn-ghost" href="<?= e(url('admin/products.php') . ($flt['status'] ? '?status=' . rawurlencode($flt['status']) : '')) ?>">ล้างตัวกรอง</a><?php endif; ?></span>
</div>
<div id="live-results" tabindex="-1">
<?php if (!$rows): ?><div class="adm-empty"><p>ไม่พบสินค้า<?= $hasFilter ? ' ตามตัวกรองที่เลือก' : '' ?></p></div><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data list-table pf-table">
  <thead><tr><th>สินค้า</th><th>ผู้ขาย</th><th class="num">ราคา</th><th>สถานะ / แก้ไข</th><th class="num">ขายได้</th><th></th></tr></thead>
  <tbody><?php foreach ($rows as $p): ?>
    <tr><td><div class="pf-item"><span class="pf-thumb" aria-hidden="true"><?php if ($p['cover'] && existing_images([['url' => $p['cover']]])): ?><img src="<?= e(url($p['cover'])) ?>" alt="" loading="lazy"><?php else: ?><?= e(strtoupper(trim(explode(',', $p['file_types'] ?: 'FILE')[0]))) ?><?php endif; ?></span><div>
        <a class="pf-title title-link" href="<?= e(url('admin/product.php?id=' . (int) $p['id'])) ?>" title="<?= e($p['title']) ?>"><strong><?= e($p['title']) ?></strong></a><div class="muted small pf-line">#<?= (int) $p['id'] ?> · <?= e($p['category_name'] ?? '-') ?></div>
        <?php if ($p['reject_reason'] && in_array($p['status'], ['rejected', 'suspended'], true)): ?><div class="error small"><?= e(str_limit($p['reject_reason'], 80)) ?></div><?php endif; ?></div></div></td>
      <td class="pf-seller"><a class="pill-link" href="<?= e(url('admin/user.php?id=' . (int) $p['seller_uid'])) ?>" title="<?= e($p['seller_name']) ?>"><span class="pf-line"><?= e($p['seller_name']) ?></span></a><?= $p['seller_role'] === 'admin' ? ' <span class="role-chip role-admin">เว็บ</span>' : '' ?></td>
      <td class="num"><?= e(Shop::baht($p['price_satang'])) ?></td>
      <td><span class="badge status-<?= e($p['status']) ?>"><?= e(Shop::STATUS_LABELS[$p['status']] ?? $p['status']) ?></span><div class="muted small nowrap"><?= e(thai_date($p['updated_at'])) ?></div></td>
      <td class="num"><?php if ($p['sales_count'] || $p['gross']): ?><?= (int) $p['sales_count'] ?><div class="muted small">฿<?= number_format($p['gross'] / 100) ?></div><?php endif; ?></td>
      <td class="pf-act"><details class="pa-menu" name="pa-menu"><summary class="btn btn-sm btn-outline">จัดการ</summary>
        <div class="pa-pop"><?php $pa = $p; $paBack = $back; require APP_ROOT . '/src/views/admin_product_actions.php'; ?>
          <a class="pill-link" href="<?= e(url('admin/product.php?id=' . (int) $p['id'])) ?>">ดูรายละเอียด ไฟล์ และผู้ซื้อ</a></div></details></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php if ($pages > 1): ?>
  <nav class="pager" aria-label="หน้า"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e($link(['page' => $i > 1 ? (string) $i : ''])) ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a><?php endfor; ?></nav>
<?php endif; ?>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
