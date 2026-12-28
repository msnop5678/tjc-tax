<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// แอดมิน: ผู้ใช้ทั้งหมด — ค้นหา / กรองตามฝั่ง แล้วกดดูข้อมูลทั้งหมดของแต่ละคน
$me = Auth::requireAdmin('users_view');
$pdo = Database::pdo();
$canManage = Team::can($me, 'users_manage');
$isOwner = Team::isOwner($me);

// เปลี่ยนฝั่งผู้ใช้ (ลูกค้า / นักบัญชี / แอดมิน) — Team::setSide ตรวจสิทธิ์ + บันทึก + ส่งอีเมลแจ้ง
if (is_post() && input('op') === 'create') {
    // เพิ่มผู้ใช้ (เช่นบัญชีทดสอบ) — ไม่บังคับอีเมล; รหัสผ่านแสดงให้แอดมินเห็นครั้งเดียวหลังสร้าง
    Auth::requirePerm($me, 'users_manage');
    $pw = (string) ($_POST['password'] ?? '');
    [$err, $newId] = Team::createUser($me, input('display_name'), input('login'), $pw, input('side_to', 'customer'));
    if ($err) {
        flash('error', $err);
        redirect(url('admin/users.php') . '?add=1');
    }
    $nu = $pdo->query('SELECT display_name, email FROM users WHERE id = ' . (int) $newId)->fetch();
    $_SESSION['adm_cred'] = ['id' => $newId, 'name' => $nu['display_name'], 'login' => Auth::loginName($nu['email']), 'password' => $pw, 'title' => 'เพิ่มผู้ใช้แล้ว'];
    flash('success', 'เพิ่มผู้ใช้ ' . $nu['display_name'] . ' แล้ว');
    redirect(url('admin/users.php'));
}
if (is_post()) {
    Auth::requirePerm($me, 'users_manage');
    $uid = (int) input('id');
    $to = input('side_to');
    $err = Team::setSide($me, $uid, $to, $suspended);
    $nm = $pdo->prepare('SELECT display_name, role FROM users WHERE id = ?');
    $nm->execute([$uid]);
    $u = $nm->fetch() ?: ['display_name' => '', 'role' => 'buyer'];
    $msg = $err ?? 'เปลี่ยน ' . $u['display_name'] . ' เป็นฝั่ง' . Auth::SIDES[$to]['label'] . ' แล้ว'
        . ($suspended ? " และระงับการขายสินค้า $suspended รายการ" : '') . ' — ส่งอีเมลแจ้งเจ้าตัวแล้ว';
    // ส่งจากหน้าแบบไม่โหลดใหม่ → ตอบ JSON (side = ฝั่งปัจจุบันจริง ใช้คืนค่าตัวเลือกเมื่อไม่สำเร็จ)
    if (wants_json()) json_reply(['ok' => $err === null, 'message' => $msg, 'side' => Auth::side($u)]);
    flash($err ? 'error' : 'success', $msg);
    redirect(safe_next(input('back'), 'admin/users.php'));
}

$q = str_limit(input('q'), 100);
$side = in_array(input('side'), ['customer', 'accountant', 'admin', 'deleted'], true) ? input('side') : '';
$page = max(1, (int) input('page', '1'));
$per = 50;

$where = ['1=1'];
$args = [];
if ($q !== '') {
    $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';
    $where[] = '(LOWER(u.email) LIKE ? OR LOWER(u.display_name) LIKE ? OR p.national_id LIKE ? OR CONCAT(p.first_name, " ", p.last_name) LIKE ? OR a.office_name LIKE ?)';
    array_push($args, $like, $like, $like, $like, $like);
}
// บัญชีที่ผู้ใช้ลบเอง (ข้อมูลส่วนตัวถูกล้างแล้ว) แยกไว้ในตัวกรอง "ลบบัญชีแล้ว"
$where[] = $side === 'deleted' ? 'u.deleted_at IS NOT NULL' : 'u.deleted_at IS NULL';
if ($side === 'admin') $where[] = "u.role = 'admin'";
if ($side === 'accountant') $where[] = "u.role = 'accountant'";
if ($side === 'customer') $where[] = "u.role NOT IN ('admin', 'accountant')";
$from = 'FROM users u LEFT JOIN provider_profiles p ON p.user_id = u.id LEFT JOIN accountant_profiles a ON a.user_id = u.id WHERE ' . implode(' AND ', $where);

$st = $pdo->prepare("SELECT COUNT(*) $from");
$st->execute($args);
$total = (int) $st->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$st = $pdo->prepare("SELECT u.id, u.email, u.display_name, u.role, u.avatar_url, u.created_at, u.deleted_at,
        p.title pv_title, p.first_name pv_first, p.last_name pv_last,
        a.office_name, a.slug,
        (SELECT COUNT(*) FROM products x WHERE x.seller_id = u.id) n_products,
        (SELECT COUNT(*) FROM orders o WHERE o.buyer_id = u.id AND o.status = 'paid') n_orders
    $from ORDER BY u.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args);
$rows = $st->fetchAll();
$counts = $pdo->query("SELECT
    SUM(role = 'admin' AND deleted_at IS NULL) admin, SUM(role = 'accountant' AND deleted_at IS NULL) accountant,
    SUM(role NOT IN ('admin', 'accountant') AND deleted_at IS NULL) customer, SUM(deleted_at IS NULL) total, SUM(deleted_at IS NOT NULL) deleted FROM users")->fetch();
$link = fn(array $over) => url('admin/users.php') . '?' . http_build_query(array_filter($over + ['q' => $q, 'side' => $side]));

$adding = $canManage && input('add') === '1';

$pageTitle = 'ผู้ใช้ทั้งหมด';
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="adm-head is-title"><?= $admTitleIcon() ?><div>
  <h2>ผู้ใช้ทั้งหมด</h2>
  <p>กดที่ชื่อเพื่อดูข้อมูลทั้งหมดของผู้ใช้<?= $canManage && $isOwner ? ' · แอดมินใช้หลังบ้านได้ทุกเมนู ถ้าต้องการให้บางเมนู ใช้หน้า <a class="pill-link" href="' . e(url('admin/team.php')) . '">ทีมงานและสิทธิ์</a>' : '' ?></p>
</div><?php if ($canManage): ?><a class="btn btn-primary" id="adm-add-btn" aria-controls="adm-add" aria-expanded="<?= $adding ? 'true' : 'false' ?>" href="<?= e($link(['add' => 1])) ?>">+ เพิ่มผู้ใช้</a><?php endif; ?></div>

<?php require APP_ROOT . '/src/views/admin_cred.php'; ?>
<?php if ($canManage): ?>
<section class="card adm-add-user" id="adm-add"<?= $adding ? '' : ' hidden' ?>>
  <h3>เพิ่มผู้ใช้</h3>
  <form method="post" action="<?= e(url('admin/users.php')) ?>" class="adm-add-form" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="create">
    <label class="field"><span>ชื่อที่แสดง</span><input type="text" name="display_name" maxlength="150" placeholder="เว้นว่าง = ใช้ชื่อผู้ใช้"></label>
    <label class="field"><span>ชื่อผู้ใช้ หรืออีเมล</span><input type="text" name="login" required autofocus maxlength="191" autocapitalize="none" spellcheck="false" placeholder="เช่น test01"></label>
    <label class="field"><span>รหัสผ่าน</span><input type="text" name="password" maxlength="100" placeholder="เว้นว่าง = สุ่มให้"></label>
    <label class="field"><span>ฝั่ง</span><select name="side_to">
      <?php foreach (Team::SIDE_ROLES as $sk => $_r): if ($sk === 'admin' && !$isOwner) continue; ?>
        <option value="<?= e($sk) ?>"><?= e(Auth::SIDES[$sk]['label']) ?></option>
      <?php endforeach; ?>
    </select></label>
    <div class="adm-add-actions"><button class="btn btn-primary">เพิ่มผู้ใช้</button><a class="btn btn-ghost" id="adm-add-cancel" href="<?= e($link([])) ?>">ยกเลิก</a></div>
  </form>
  <p class="muted small">ใช้สร้างบัญชีทดสอบได้โดยไม่ต้องมีอีเมล · ชื่อผู้ใช้ใช้ a-z 0-9 . _ - ถ้ากรอกอีเมล ระบบจะถือว่ายืนยันอีเมลแล้ว · แอดมินต้องมีอีเมลจริง</p>
</section>
<?php endif; ?>

<div class="users-bar">
  <nav class="adm-subtabs live-tabs" aria-label="กรองตามฝั่ง">
    <?php foreach (['' => ['ทั้งหมด', $counts['total']], 'customer' => ['ลูกค้า', $counts['customer']], 'accountant' => ['นักบัญชี', $counts['accountant']], 'admin' => ['แอดมิน', $counts['admin']], 'deleted' => ['ลบบัญชีแล้ว', $counts['deleted']]] as $k => [$label, $n]): ?>
      <a href="<?= e($link(['side' => $k, 'page' => null])) ?>"<?= $side === $k ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?> <span class="users-n"><?= number_format((int) $n) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" class="adm-search" id="live-search">
    <input type="hidden" name="side" value="<?= e($side) ?>">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="ชื่อ อีเมล เลขบัตร หรือสำนักงาน" aria-label="ค้นหาด้วยชื่อ ชื่อผู้ใช้ อีเมล เลขบัตรประชาชน หรือชื่อสำนักงาน">
    <button class="btn btn-primary btn-sm">ค้นหา</button>
  </form>
</div>

<p class="muted small live-found" role="status"><?= $q !== '' ? 'พบ ' . number_format($total) . ' คน' : '' ?></p>
<div id="live-results" tabindex="-1">
<?php if (!$rows): ?><div class="adm-empty"><p>ไม่พบผู้ใช้ตามเงื่อนไขนี้</p></div><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data list-table users-table">
  <thead><tr><th>ผู้ใช้</th><th>ฝั่ง</th><th>ผู้ให้บริการ / สำนักงาน</th><th class="num">สินค้า</th><th class="num">ซื้อแล้ว</th><th>สมัครเมื่อ</th></tr></thead>
  <tbody><?php foreach ($rows as $r): $rs = Auth::side($r); ?>
    <tr>
      <td><div class="users-who"><?= avatar_html($r, 'set-avatar-sm') ?><div><a class="title-link" href="<?= e(url('admin/user.php?id=' . (int) $r['id'])) ?>"><strong><?= e($r['display_name']) ?></strong></a>
        <div class="muted small"><?= e(Auth::hasEmail($r['email']) ? $r['email'] : 'ชื่อผู้ใช้: ' . Auth::loginName($r['email'])) ?></div></div></div></td>
      <td><?php if ($r['deleted_at']): ?><span class="badge">ลบแล้ว <?= e(thai_date($r['deleted_at'])) ?></span>
        <?php elseif ($canManage && (int) $r['id'] !== (int) $me['id'] && ($isOwner || $rs !== 'admin')): ?>
          <form method="post" class="side-form" data-ajax>
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($link(['page' => $page > 1 ? $page : null])) ?>">
            <select name="side_to" class="side-select role-<?= e($rs) ?>" data-current="<?= e($rs) ?>" aria-label="ฝั่งของ <?= e($r['display_name']) ?>" data-autosubmit
              data-confirm-change="เปลี่ยน “<?= e($r['display_name']) ?>” จาก{from}เป็น{to}?<?= $rs === 'accountant' && (int) $r['n_products'] ? ' ถ้าเปลี่ยนเป็นลูกค้า สินค้าที่วางขายอยู่จะถูกระงับการขาย' : '' ?> ระบบจะส่งอีเมลแจ้งเจ้าตัว" data-confirm-title="เปลี่ยนฝั่งผู้ใช้" data-confirm-ok="เปลี่ยนฝั่ง">
              <?php foreach (Auth::SIDES as $sk => $sv): if ($sk === 'admin' && !$isOwner) continue; ?>
                <option value="<?= e($sk) ?>"<?= $sk === $rs ? ' selected' : '' ?>><?= e($sv['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-ghost btn-sm">บันทึก</button></noscript>
          </form>
        <?php else: ?><span class="role-chip role-<?= e($rs) ?>"><?= e(Auth::SIDES[$rs]['label']) ?></span><?php if ((int) $r['id'] === (int) $me['id']): ?> <span class="muted small">(คุณ)</span><?php endif; ?><?php endif; ?></td>
      <td><?php if ($r['office_name'] !== null): ?><a href="<?= e(url('accountant.php?slug=' . rawurlencode($r['slug']))) ?>" class="users-office pill-link is-out" target="_blank"><?= e($r['office_name']) ?></a><?php endif; ?><?php if ($r['pv_first'] !== null): ?><div class="muted small"><?= e($r['pv_title'] . $r['pv_first'] . ' ' . $r['pv_last']) ?></div><?php endif; ?></td>
      <td class="num"><?= (int) $r['n_products'] ?: '' ?></td>
      <td class="num"><?= (int) $r['n_orders'] ?: '' ?></td>
      <td class="small nowrap"><?= e(thai_date($r['created_at'])) ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php if ($pages > 1): ?>
  <nav class="pager" aria-label="หน้า"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e($link(['page' => $i > 1 ? $i : null])) ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a><?php endfor; ?></nav>
<?php endif; ?>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
