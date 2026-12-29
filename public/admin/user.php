<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// แอดมิน: ข้อมูลทั้งหมดของผู้ใช้ 1 คน (บัญชี, ข้อมูลผู้ให้บริการ, สำนักงาน, บัญชีรับเงิน, สินค้า, การซื้อ, การขาย, คำขอติดต่อ, รีวิว)
$me = Auth::requireAdmin('users_view');
$pdo = Database::pdo();
$uid = (int) input('id');
$st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$st->execute([$uid]);
$u = $st->fetch();
if (!$u) not_found();
$canManage = Team::can($me, 'users_manage');
$adminPw = $u['deleted_at'] ? null : Team::viewAdminPassword($me, $u);   // รหัสที่แอดมินตั้งให้ (ถ้าผู้ใช้ยังไม่เปลี่ยนเอง)

// ตั้งรหัสผ่านใหม่ให้ผู้ใช้ (รหัสเดิมดูไม่ได้ เก็บแบบเข้ารหัสทางเดียว) — แสดงรหัสใหม่ให้แอดมินเห็นครั้งเดียว
if (is_post() && input('op') === 'password') {
    Auth::requirePerm($me, 'users_manage');
    $pw = (string) ($_POST['password'] ?? '');
    $err = Team::resetPassword($me, $uid, $pw);
    if ($err) flash('error', $err);
    else {
        $_SESSION['adm_cred'] = ['id' => $uid, 'name' => $u['display_name'], 'login' => Auth::loginName($u['email']), 'password' => $pw, 'title' => 'ตั้งรหัสผ่านใหม่แล้ว'];
        flash('success', 'ตั้งรหัสผ่านใหม่ให้ ' . $u['display_name'] . ' แล้ว — เครื่องที่จดจำไว้ต้องยืนยันใหม่');
    }
    redirect(url('admin/user.php') . '?id=' . $uid);
}
if (is_post() && input('op') === 'account') {
    Auth::requirePerm($me, 'users_manage');
    $err = Team::updateUser($me, $uid, input('display_name'), input('login'), input('phone'));
    flash($err ? 'error' : 'success', $err ?: 'บันทึกข้อมูลบัญชีลูกค้าแล้ว');
    redirect(url('admin/user.php') . '?id=' . $uid);
}

$side = Auth::side($u);
$pv = Providers::find($uid);
$posNames = array_column(Providers::positions(), 'name', 'id');
$office = Accountants::findByUser($uid);
$seller = Shop::sellerAccount($uid);
$q = function (string $sql) use ($pdo, $uid): array { $s = $pdo->prepare($sql); $s->execute([$uid]); return $s->fetchAll(); };
$products = $q('SELECT p.*, c.name category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.seller_id = ? ORDER BY p.id DESC');
$orders = $q('SELECT o.*, (SELECT COUNT(*) FROM order_items i WHERE i.order_id = o.id) n_items FROM orders o WHERE o.buyer_id = ? ORDER BY o.id DESC LIMIT 100');
$sales = $q("SELECT COUNT(*) n, COALESCE(SUM(i.price_satang), 0) gross, COALESCE(SUM(i.commission_satang), 0) fee, COALESCE(SUM(i.seller_net_satang), 0) net
             FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.seller_id = ? AND o.status = 'paid'")[0];
$payouts = $q('SELECT * FROM payouts WHERE seller_id = ? ORDER BY id DESC LIMIT 50');
$leads = $office ? $pdo->query('SELECT * FROM leads WHERE accountant_id = ' . (int) $office['id'] . ' ORDER BY id DESC LIMIT 100')->fetchAll() : [];
$reviews = $q('SELECT r.*, p.title product_title, a.office_name FROM reviews r LEFT JOIN products p ON p.id = r.product_id LEFT JOIN accountant_profiles a ON a.id = r.accountant_id WHERE r.user_id = ? ORDER BY r.id DESC');
$statusTh = ['pending' => 'รอชำระ', 'paid' => 'ชำระแล้ว', 'cancelled' => 'ยกเลิก', 'refunded' => 'คืนเงินแล้ว', 'failed' => 'ไม่สำเร็จ'];
$leadTh = ['new' => 'ใหม่', 'contacted' => 'ติดต่อแล้ว', 'closed' => 'ปิดงาน'];
$payTh = ['pending' => 'รอโอน', 'paid' => 'โอนแล้ว', 'failed' => 'โอนไม่สำเร็จ'];
$dash = '<span class="muted">—</span>';

$pageTitle = 'ผู้ใช้: ' . $u['display_name'];
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<p><a class="pill-link is-back" href="<?= e(url('admin/users.php')) ?>">ผู้ใช้ทั้งหมด</a></p>
<?php if ($u['deleted_at']): ?>
  <div class="alert alert-error">ผู้ใช้ลบบัญชีนี้เองเมื่อ <?= e(thai_date($u['deleted_at'])) ?> — ข้อมูลส่วนตัวถูกล้างแล้ว ที่เหลือคือคำสั่งซื้อและเอกสารโอนเงิน/ภาษีที่ต้องเก็บตามกฎหมาย</div>
<?php endif; ?>
<div class="adm-head is-title"><?= $admTitleIcon() ?><div>
  <h2><?= e($u['display_name']) ?> <span class="role-chip role-<?= e($side) ?>"><?= e(Auth::SIDES[$side]['label']) ?></span></h2>
  <p>รหัสผู้ใช้ #<?= $uid ?> · <?= e(Auth::hasEmail($u['email']) ? 'อีเมล ' . $u['email'] : 'ชื่อผู้ใช้ ' . Auth::loginName($u['email']) . ' (ไม่มีอีเมล)') ?> · สมัครเมื่อ <?= e(thai_date($u['created_at'])) ?></p>
</div></div>

<?php require APP_ROOT . '/src/views/admin_cred.php'; ?>
<div class="dash-stats uv-stats">
  <div class="dash-stat"><span class="ds-label">สินค้า</span><span class="ds-num"><?= count($products) ?></span><span class="ds-sub">วางขาย <?= count(array_filter($products, fn($p) => $p['status'] === 'approved')) ?></span></div>
  <div class="dash-stat"><span class="ds-label">ขายได้ (บาท)</span><span class="ds-num"><?= number_format($sales['gross'] / 100) ?></span><span class="ds-sub"><?= (int) $sales['n'] ?> รายการ · ผู้ขายได้ ฿<?= number_format($sales['net'] / 100, 2) ?></span></div>
  <div class="dash-stat"><span class="ds-label">คำสั่งซื้อของผู้ใช้</span><span class="ds-num"><?= count($orders) ?></span><span class="ds-sub">ชำระแล้ว <?= count(array_filter($orders, fn($o) => $o['status'] === 'paid')) ?></span></div>
  <div class="dash-stat"><span class="ds-label">คำขอติดต่อที่ได้รับ</span><span class="ds-num"><?= count($leads) ?></span><span class="ds-sub">รีวิวที่เขียน <?= count($reviews) ?></span></div>
</div>

<div class="uv-grid">
  <section class="card uv-card">
    <h3>บัญชี</h3>
    <dl class="uv-dl">
      <dt>ชื่อที่แสดง</dt><dd><?= e($u['display_name']) ?></dd>
      <dt>เข้าสู่ระบบด้วย</dt><dd class="mono"><?= e(Auth::loginName($u['email'])) ?></dd>
      <dt>เบอร์โทร</dt><dd><?= $u['phone'] ? e($u['phone']) : $dash ?></dd>
      <dt>บทบาทในระบบ</dt><dd class="mono"><?= e($u['role']) ?></dd>
      <dt>ยืนยันตัวตน 2 ขั้น</dt><dd><?= TwoFactor::requiredFor($u) ? '<span class="badge status-approved">บังคับ (แอดมิน)</span>' : ($u['totp_enabled_at'] ? '<span class="badge status-approved">เปิด</span> ตั้งแต่ ' . e(thai_date($u['totp_enabled_at'])) : '<span class="badge">ปิด</span>') ?> <span class="muted small">รหัสทางอีเมล</span></dd>
      <dt>ยืนยันอีเมล</dt><dd><?= !Auth::hasEmail($u['email']) ? $dash : ($u['email_verified_at'] ? e(thai_date($u['email_verified_at'])) : '<span class="badge">ยังไม่ยืนยัน</span>') ?></dd>
      <dt>เปลี่ยนรหัสผ่านล่าสุด</dt><dd><?= $u['password_changed_at'] ? e(thai_date($u['password_changed_at'])) : $dash ?></dd>
      <dt>รหัสผ่าน</dt>
      <?php if ($adminPw !== null): ?>
      <dd><details class="uv-pw-show"><summary>แสดงรหัสผ่าน</summary><code class="mono"><?= e($adminPw) ?></code></details>
        <span class="muted small">แอดมินตั้งให้ ผู้ใช้ยังไม่ได้เปลี่ยนเอง</span></dd>
      <?php else: ?>
      <dd class="muted small">ผู้ใช้ตั้งเอง — เก็บแบบเข้ารหัสทางเดียว ดูไม่ได้<?= $canManage && !$u['deleted_at'] ? ' (ตั้งใหม่ได้ด้านล่าง แล้วจะดูได้)' : '' ?></dd>
      <?php endif; ?>
    </dl>
    <?php if ($canManage && !$u['deleted_at'] && $uid !== (int) $me['id']): ?>
    <form method="post" class="uv-pw-form uv-account-form" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="op" value="account">
      <h4>แก้ไขข้อมูลบัญชีลูกค้า</h4>
      <label class="field"><span>ชื่อที่แสดง</span><input type="text" name="display_name" maxlength="150" value="<?= e($u['display_name']) ?>" required></label>
      <label class="field"><span>ชื่อเข้าสู่ระบบ หรืออีเมล</span><input type="text" name="login" maxlength="191" value="<?= e(Auth::loginName($u['email'])) ?>" required autocapitalize="none" spellcheck="false"></label>
      <label class="field"><span>เบอร์โทร</span><input type="tel" name="phone" maxlength="30" value="<?= e((string) $u['phone']) ?>"></label>
      <button class="btn btn-primary btn-sm" data-confirm="บันทึกข้อมูลบัญชีของ <?= e($u['display_name']) ?>?">บันทึกข้อมูล</button>
      <p class="muted small">หากเปลี่ยนอีเมล ระบบจะให้ลูกค้ายืนยันอีเมลใหม่ก่อนใช้งานสิทธิ์ที่ต้องยืนยันตัวตน</p>
    </form>
    <form method="post" class="uv-pw-form" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="password">
      <input type="text" name="password" maxlength="100" placeholder="รหัสใหม่ (เว้นว่าง = สุ่มให้)" aria-label="รหัสผ่านใหม่">
      <button class="btn btn-ghost btn-sm" data-confirm="ตั้งรหัสผ่านใหม่ให้ <?= e($u['display_name']) ?>? รหัสเดิมจะใช้ไม่ได้ทันที" data-confirm-title="ตั้งรหัสผ่านใหม่" data-confirm-ok="ตั้งรหัสผ่าน">ตั้งรหัสผ่านใหม่</button>
    </form>
    <?php endif; ?>
  </section>

  <section class="card uv-card">
    <h3>ข้อมูลผู้ให้บริการ <span class="muted small">(ไม่เปิดเผยต่อสาธารณะ)</span></h3>
    <?php if (!$pv): ?><p class="muted">ยังไม่ได้กรอก</p><?php else: ?>
    <dl class="uv-dl">
      <dt>ชื่อ-นามสกุล</dt><dd><?= e(Providers::fullName($pv)) ?></dd>
      <dt>เลขบัตรประชาชน</dt><dd class="mono"><?= e($pv['national_id']) ?></dd>
      <dt>ที่อยู่ตามบัตร</dt><dd><?= e(Providers::fullAddress($pv)) ?></dd>
      <dt>รูปแบบงาน</dt><dd><span class="work-badge work-<?= e($pv['work_type']) ?>"><?= e(Providers::workLabel($pv['work_type'])) ?></span></dd>
      <dt>ตำแหน่ง</dt><dd class="pos-list"><?php foreach ($pv['position_ids'] as $pid): ?><span class="chip"><?= e($posNames[$pid] ?? '#' . $pid) ?></span><?php endforeach; ?><?= $pv['position_ids'] ? '' : $dash ?></dd>
      <dt>กรอกเมื่อ / แก้ล่าสุด</dt><dd><?= e(thai_date($pv['created_at'])) ?> / <?= e(thai_date($pv['updated_at'])) ?></dd>
    </dl>
    <?php endif; ?>
  </section>

  <section class="card uv-card">
    <h3>สำนักงานในทำเนียบ</h3>
    <?php if (!$office): ?><p class="muted">ยังไม่ได้ลงโปรไฟล์</p><?php else: ?>
    <dl class="uv-dl">
      <dt>ชื่อสำนักงาน</dt><dd><a class="pill-link is-out" href="<?= e(url('accountant.php?slug=' . rawurlencode($office['slug']))) ?>" target="_blank"><?= e($office['office_name']) ?></a></dd>
      <dt>ที่ตั้ง</dt><dd><?= e(trim($office['address'] . ' ' . $office['district'] . ' ' . $office['province'])) ?></dd>
      <dt>ติดต่อ</dt><dd><?= e(trim(($office['phone'] ? 'โทร ' . $office['phone'] : '') . ($office['line_id'] ? ' · LINE ' . $office['line_id'] : ''))) ?: $dash ?></dd>
      <dt>CPA / TA</dt><dd class="mono"><?= e(($office['license_cpa'] ?: '-') . ' / ' . ($office['license_ta'] ?: '-')) ?></dd>
      <dt>แพ็กเกจ / ยืนยันตัวตน</dt><dd><?= e(strtoupper($office['plan'])) ?> · <?= $office['is_verified'] ? '<span class="badge status-approved">ยืนยันแล้ว</span>' : '<span class="badge">ยังไม่ยืนยัน</span>' ?></dd>
      <dt>รีวิว</dt><dd><?= (int) $office['rating_count'] ? number_format((float) $office['rating_avg'], 1) . ' ★ (' . (int) $office['rating_count'] . ' รีวิว)' : 'ยังไม่มี' ?></dd>
    </dl>
    <?php endif; ?>
  </section>

  <section class="card uv-card">
    <h3>บัญชีรับเงิน</h3>
    <?php if (!$seller): ?><p class="muted">ยังไม่ได้กรอก</p><?php else: ?>
    <dl class="uv-dl">
      <dt>ชื่อบัญชี</dt><dd><?= e($seller['legal_name']) ?> <span class="muted small">(<?= $seller['entity_type'] === 'company' ? 'นิติบุคคล' : 'บุคคลธรรมดา' ?>)</span></dd>
      <dt>เลขผู้เสียภาษี</dt><dd class="mono"><?= e($seller['tax_id']) ?></dd>
      <dt>ธนาคาร</dt><dd><?= Shop::bankBadge($seller['bank_code']) ?> <span class="mono"><?= e($seller['bank_account']) ?></span></dd>
      <dt>ที่อยู่ (50 ทวิ)</dt><dd><?= e((string) $seller['address']) ?></dd>
      <dt>สถานะ / ค่าธรรมเนียม</dt><dd><?= $seller['verified'] ? '<span class="badge live">ตรวจแล้ว</span>' : '<span class="badge">ยังไม่ตรวจ</span>' ?> · <?= e(rtrim(rtrim((string) $seller['commission_pct'], '0'), '.')) ?>%</dd>
    </dl>
    <?php endif; ?>
  </section>
</div>

<?php $moreUrl = count($products) > 10 && Team::can($me, 'products_manage', 'products_review') ? url('admin/products.php?q=' . rawurlencode($u['display_name'])) : null; ?>
<h3 class="uv-h">สินค้าที่ลงขาย<?php if ($moreUrl): ?> <a class="pill-link" href="<?= e($moreUrl) ?>">ดูทั้งหมด <?= count($products) ?></a><?php endif; ?></h3>
<?php if (!$products): ?><p class="muted">ไม่มี</p><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>สินค้า</th><th>หมวด</th><th class="num">ราคา</th><th>สถานะ</th><th class="num">ขายได้</th><th>แก้ไขล่าสุด</th></tr></thead>
  <tbody><?php foreach ($moreUrl ? array_slice($products, 0, 10) : $products as $p): ?>
    <tr><td><a class="title-link" href="<?= e(url('product.php?slug=' . rawurlencode($p['slug']))) ?>" target="_blank"><?= e($p['title']) ?></a><?php if ($p['reject_reason'] && $p['status'] === 'rejected'): ?><div class="error small"><?= e($p['reject_reason']) ?></div><?php endif; ?></td>
      <td class="small"><?= e($p['category_name'] ?? '-') ?></td><td class="num"><?= e(Shop::baht($p['price_satang'])) ?></td>
      <td><span class="badge status-<?= e($p['status']) ?>"><?= e(Shop::STATUS_LABELS[$p['status']] ?? $p['status']) ?></span></td>
      <td class="num"><?= (int) $p['sales_count'] ?></td><td class="small"><?= e(thai_date($p['updated_at'])) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<h3 class="uv-h">คำสั่งซื้อ (ผู้ใช้เป็นผู้ซื้อ)</h3>
<?php if (!$orders): ?><p class="muted">ไม่มี</p><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>เลขที่</th><th class="num">รายการ</th><th class="num">ยอด</th><th>สถานะ</th><th>ใบกำกับภาษีในนาม</th><th>วันที่</th></tr></thead>
  <tbody><?php foreach ($orders as $o): ?>
    <tr><td class="mono"><?= e($o['order_no']) ?></td><td class="num"><?= (int) $o['n_items'] ?></td><td class="num"><?= e(Shop::baht($o['total_satang'])) ?></td>
      <td><span class="badge status-<?= e($o['status']) ?>"><?= e($statusTh[$o['status']] ?? $o['status']) ?></span></td>
      <td class="small"><?= $o['invoice_name'] ? e($o['invoice_name']) . ($o['invoice_tax_id'] ? ' · <span class="mono">' . e($o['invoice_tax_id']) . '</span>' : '') : $dash ?></td>
      <td class="small"><?= e(thai_date($o['created_at'])) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<?php if ($payouts): ?>
<h3 class="uv-h">การโอนรายได้</h3>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>งวด</th><th class="num">ยอดขาย</th><th class="num">หัก ณ ที่จ่าย</th><th class="num">โอนสุทธิ</th><th>สถานะ</th><th>อ้างอิง</th></tr></thead>
  <tbody><?php foreach ($payouts as $po): ?>
    <tr><td class="small"><?= e(thai_date($po['period_start'])) ?> – <?= e(thai_date($po['period_end'])) ?></td><td class="num"><?= e(Shop::baht($po['gross_satang'])) ?></td>
      <td class="num"><?= e(Shop::baht($po['wht_satang'])) ?></td><td class="num"><strong><?= e(Shop::baht($po['net_satang'])) ?></strong></td>
      <td><span class="badge status-<?= e($po['status'] === 'paid' ? 'paid' : ($po['status'] === 'failed' ? 'failed' : 'pending')) ?>"><?= e($payTh[$po['status']] ?? $po['status']) ?></span></td>
      <td class="small mono"><?= e((string) $po['transfer_ref']) ?: $dash ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<?php if ($office): ?>
<h3 class="uv-h">คำขอติดต่อที่ได้รับ</h3>
<?php if (!$leads): ?><p class="muted">ไม่มี</p><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>ผู้ติดต่อ</th><th>ช่องทาง</th><th>ข้อความ</th><th>สถานะ</th><th>วันที่</th></tr></thead>
  <tbody><?php foreach ($leads as $l): ?>
    <tr><td><?= e($l['name']) ?></td><td class="small"><?= e(trim(($l['phone'] ?? '') . ' ' . ($l['email'] ?? ''))) ?></td>
      <td class="small"><?= e(str_limit((string) $l['message'], 120)) ?></td><td><?= e($leadTh[$l['status']] ?? $l['status']) ?></td><td class="small"><?= e(thai_date($l['created_at'])) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php endif; ?>

<h3 class="uv-h">รีวิวที่เขียน</h3>
<?php if (!$reviews): ?><p class="muted">ไม่มี</p><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>รีวิวถึง</th><th>คะแนน</th><th>ความเห็น</th><th>วันที่</th></tr></thead>
  <tbody><?php foreach ($reviews as $r): ?>
    <tr><td><?= e($r['office_name'] ?? $r['product_title'] ?? '-') ?></td><td><?= str_repeat('★', (int) $r['rating']) ?></td><td class="small"><?= e((string) $r['comment']) ?></td><td class="small"><?= e(thai_date($r['created_at'])) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
