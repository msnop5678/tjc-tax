<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireAdmin();
$pdo = Database::pdo();

if (is_post()) {
    verify_csrf();
    $act = input('action');
    $id = (int) input('id');
    $actPerm = ['approve' => 'products_review', 'reject' => 'products_review', 'verify_seller' => 'sellers_verify', 'verify_accountant' => 'offices_verify',
        'plan' => 'offices_verify', 'mail_retry' => 'emails', 'mail_process' => 'emails', 'order_refund' => 'orders_refund', 'attempt_refunded' => 'orders_refund'];
    if (!isset($actPerm[$act])) redirect(url('admin/'));
    Auth::requirePerm($me, $actPerm[$act]);
    switch ($act) {
        case 'approve':
            if (Shop::approve($id, (int) $me['id'], (int) input('file'))) {
                Notify::productReviewed($id, true);
                flash('success', 'อนุมัติสินค้าแล้ว');
            } elseif (Scanner::hasInfected($id)) {
                flash('error', 'อนุมัติไม่ได้: ตรวจพบมัลแวร์ในไฟล์ของสินค้านี้ — กรุณาปฏิเสธพร้อมแจ้งเหตุผลให้ผู้ขาย');
            } elseif ((Shop::find($id)['status'] ?? '') !== 'pending') {
                flash('warn', 'สินค้านี้ถูกจัดการไปแล้ว');
            } elseif (!Shop::onDisk(Shop::newestFile($id))) {
                flash('error', 'อนุมัติไม่ได้: ไม่พบไฟล์ของสินค้านี้ในระบบ — กรุณาปฏิเสธและแจ้งผู้ขายให้อัปโหลดไฟล์ใหม่');
            } else {
                flash('warn', 'ยังไม่ได้อนุมัติ: ผู้ขายเปลี่ยนไฟล์หลังจากที่คุณเปิดหน้านี้ กรุณาตรวจไฟล์ใหม่แล้วกดอนุมัติอีกครั้ง');
            }
            break;
        case 'reject':
            $reason = str_limit(input('reason'), 500);
            if ($reason === '') { flash('error', 'กรุณาระบุเหตุผลที่ไม่อนุมัติ'); break; }
            if (Shop::reject($id, $reason, (int) $me['id'])) Notify::productReviewed($id, false, $reason);
            flash('success', 'ไม่อนุมัติสินค้าแล้ว');
            break;
        case 'verify_seller':
            $pdo->prepare('UPDATE seller_accounts SET verified = 1 - verified WHERE user_id = ?')->execute([$id]);
            break;
        case 'verify_accountant':
            $pdo->prepare('UPDATE accountant_profiles SET is_verified = 1 - is_verified WHERE id = ?')->execute([$id]);
            $on = $pdo->prepare('SELECT office_name, is_verified FROM accountant_profiles WHERE id = ?');
            $on->execute([$id]);
            if ($o = $on->fetch()) flash('success', ($o['is_verified'] ? 'ยืนยัน “' : 'ยกเลิกการยืนยัน “') . $o['office_name'] . '” แล้ว');
            break;
        case 'mail_retry':
            $pdo->prepare("UPDATE email_outbox SET status = 'queued', attempts = 0, send_after = NOW(), last_error = NULL WHERE id = ? AND status = 'failed'")->execute([$id]);
            Mail::deliver($id);
            break;
        case 'mail_process':
            $r = Mail::processQueue();
            flash($r['failed'] ? 'error' : 'success', "ส่งสำเร็จ {$r['sent']} ฉบับ" . ($r['failed'] ? ", ไม่สำเร็จ {$r['failed']} ฉบับ" : ''));
            break;
        case 'order_refund':
            $err = Shop::refundOrder($id);
            flash($err ? 'error' : 'success', $err ?? 'บันทึกคืนเงินแล้ว ยกเลิกสิทธิ์ดาวน์โหลดและไม่นับเป็นรายได้ผู้ขาย');
            break;
        case 'attempt_refunded':
            $pdo->prepare("UPDATE payment_attempts SET status = 'refunded' WHERE id = ? AND status = 'duplicate'")->execute([$id]);
            flash('success', 'บันทึกว่าคืนเงินรายการจ่ายซ้ำแล้ว');
            break;
        case 'plan':
            if (in_array(input('plan'), ['free', 'pro', 'premium'], true)) {
                $pdo->prepare('UPDATE accountant_profiles SET plan = ? WHERE id = ?')->execute([input('plan'), $id]);
                $on = $pdo->prepare('SELECT office_name FROM accountant_profiles WHERE id = ?');
                $on->execute([$id]);
                flash('success', 'เปลี่ยนแพ็กเกจของ “' . $on->fetchColumn() . '” เป็น ' . input('plan') . ' แล้ว');
            }
            break;
    }
    redirect(safe_next(input('back'), 'admin/?tab=' . rawurlencode(input('tab', 'products'))));
}

$tabPerm = ['products' => 'products_review', 'sellers' => 'sellers_verify', 'accountants' => 'offices_verify', 'orders' => 'orders_view', 'emails' => 'emails'];
$tab = isset($tabPerm[input('tab')]) ? input('tab') : 'overview';
if ($tab !== 'overview') Auth::requirePerm($me, $tabPerm[$tab]);
$can = fn(string ...$p) => Team::can($me, ...$p);
$mailStats = $pdo->query("SELECT status, COUNT(*) n FROM email_outbox GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$pending = Shop::pendingProducts();
$stats = $pdo->query("SELECT
    (SELECT COUNT(*) FROM users) users,
    (SELECT COUNT(*) FROM accountant_profiles) accountants,
    (SELECT COUNT(*) FROM products WHERE status = 'approved') products,
    (SELECT COUNT(*) FROM orders WHERE status = 'paid') orders,
    (SELECT COALESCE(SUM(total_satang), 0) FROM orders WHERE status = 'paid') gmv,
    (SELECT COALESCE(SUM(oi.commission_satang), 0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status = 'paid') revenue")->fetch();
$statusTh = ['pending' => 'รอชำระ', 'paid' => 'ชำระแล้ว', 'cancelled' => 'ยกเลิก', 'refunded' => 'คืนเงินแล้ว', 'failed' => 'ไม่สำเร็จ'];

$pageTitle = 'ผู้ดูแลระบบ';
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<?php if ($tab === 'overview'): ?>
<section class="adm-welcome">
  <span class="adm-welcome-mark" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg></span>
  <div class="adm-welcome-text">
    <span class="adm-welcome-eyebrow">หลังบ้าน · <?= e(thai_date(date('Y-m-d'))) ?></span>
    <h1>สวัสดี <?= e($me['display_name']) ?></h1>
    <p><?= Team::isOwner($me) ? 'เจ้าของระบบ — ดูแลได้ทุกเมนู และกำหนดสิทธิ์ให้ทีมงาน' : 'ทีมงาน — ใช้ได้ ' . count(Team::permsOf($me) ?? []) . ' เมนูตามสิทธิ์ที่ได้รับ' ?></p>
  </div>
  <div class="adm-welcome-actions">
    <?php if ($can('products_review')): ?><a class="btn btn-primary" href="?tab=products">ตรวจสินค้า</a><?php endif; ?>
    <?php if ($can('team')): ?><a class="btn btn-ghost" href="<?= e(url('admin/team.php')) ?>">ทีมงานและสิทธิ์</a>
    <?php elseif ($can('users_view')): ?><a class="btn btn-ghost" href="<?= e(url('admin/users.php')) ?>">ผู้ใช้ทั้งหมด</a><?php endif; ?>
  </div>
</section>
<?php endif; ?>
<div class="container">

  <?php if ($tab === 'overview'):
      $ov = $pdo->query("SELECT
          (SELECT COUNT(*) FROM users WHERE role NOT IN ('admin', 'accountant')) customers,
          (SELECT COUNT(*) FROM users WHERE role = 'accountant') accountants,
          (SELECT COUNT(*) FROM users WHERE role = 'admin') admins,
          (SELECT COUNT(*) FROM users WHERE created_at >= CURDATE() - INTERVAL 7 DAY) new_users,
          (SELECT COUNT(*) FROM provider_profiles) providers,
          (SELECT COUNT(*) FROM provider_profiles WHERE work_type IN ('freelance', 'both')) freelancers,
          (SELECT COUNT(*) FROM provider_profiles WHERE work_type IN ('fulltime', 'both')) fulltimers,
          (SELECT COUNT(*) FROM accountant_profiles) offices,
          (SELECT COUNT(*) FROM accountant_profiles WHERE is_verified = 1) offices_verified,
          (SELECT COUNT(*) FROM leads) leads,
          (SELECT COUNT(*) FROM leads WHERE status = 'new') leads_new,
          (SELECT COUNT(*) FROM reviews) reviews,
          (SELECT COUNT(*) FROM products) products_all,
          (SELECT COUNT(*) FROM products WHERE status = 'hidden') products_hidden,
          (SELECT COUNT(*) FROM orders) orders_all,
          (SELECT COUNT(*) FROM orders WHERE status = 'refunded') orders_refunded,
          (SELECT COALESCE(SUM(oi.seller_net_satang), 0) FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN users s ON s.id = oi.seller_id
              WHERE o.status = 'paid' AND s.role <> 'admin' AND NOT EXISTS (SELECT 1 FROM payout_items pi WHERE pi.order_item_id = oi.id)) unpaid_sellers,
          (SELECT COALESCE(SUM(net_satang), 0) FROM payouts WHERE status = 'paid') paid_sellers")->fetch();
      $recentUsers = $pdo->query('SELECT id, email, display_name, role, created_at FROM users ORDER BY id DESC LIMIT 8')->fetchAll();
      $recentOrders = $pdo->query('SELECT o.order_no, o.total_satang, o.status, o.created_at, u.id uid, u.display_name FROM orders o JOIN users u ON u.id = o.buyer_id ORDER BY o.id DESC LIMIT 8')->fetchAll();
      $recentLeads = $pdo->query('SELECT l.name, l.source, l.status, l.created_at, a.office_name, a.user_id FROM leads l JOIN accountant_profiles a ON a.id = l.accountant_id ORDER BY l.id DESC LIMIT 8')->fetchAll();
      $n = fn($v) => number_format((int) $v); ?>
    <?php
    // งานที่ต้องทำ: ดึงตัวเลขเดียวกับเมนูด้านข้าง (admin_nav.php คำนวณไว้แล้วใน $admCounts)
    // [ไอคอน, ชื่อ, ลิงก์, จำนวน, สิทธิ์ที่ต้องมี] — ทีมงานเห็นเฉพาะงานของเมนูที่ตัวเองใช้ได้
    $todo = array_values(array_filter([
        ['products', 'สินค้ารอตรวจ', '?tab=products', (int) $admCounts['products'], 'products_review'],
        ['sellers', 'บัญชีรับเงินรอยืนยัน', '?tab=sellers', (int) $admCounts['sellers'], 'sellers_verify'],
        ['accountants', 'ใบอนุญาตรอตรวจ', '?tab=accountants', (int) $admCounts['accountants'], 'offices_verify'],
        ['messages', 'ข้อความติดต่อใหม่', url('admin/messages.php'), (int) $admCounts['messages'], 'messages'],
        ['orders', 'ชำระเงินซ้ำ', '?tab=orders', (int) $admCounts['orders'], 'orders_view'],
        ['emails', 'อีเมลส่งไม่สำเร็จ', '?tab=emails', (int) $admCounts['emails'], 'emails'],
    ], fn($t) => $can($t[4])));
    $todoN = array_sum(array_column($todo, 3));
    $ico = fn(string $k) => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $admIcons[$k] . '</svg>';

    // ยอดขายตามช่วงเวลา + กราฟ (ต้องมีสิทธิ์ดูคำสั่งซื้อ)
    $periods = ['7' => '7 วัน', '30' => '30 วัน', 'year' => 'ปีนี้'];
    $per = isset($periods[input('p')]) ? input('p') : '30';
    if ($can('orders_view')) {
        $from = $per === 'year' ? date('Y-01-01') : date('Y-m-d', strtotime('-' . ((int) $per - 1) . ' days'));
        $st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(o.total_satang), 0) gmv,
                COALESCE((SELECT SUM(oi.commission_satang) FROM order_items oi JOIN orders o2 ON o2.id = oi.order_id WHERE o2.status = 'paid' AND o2.paid_at >= ?), 0) fee
            FROM orders o WHERE o.status = 'paid' AND o.paid_at >= ?");
        $st->execute([$from, $from]);
        $kpi = $st->fetch();
        $bucket = $per === 'year' ? "DATE_FORMAT(paid_at, '%Y-%m')" : 'DATE(paid_at)';
        $st = $pdo->prepare("SELECT $bucket k, SUM(total_satang) v FROM orders WHERE status = 'paid' AND paid_at >= ? GROUP BY k");
        $st->execute([$from]);
        $byKey = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $thM = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        $bars = [];
        if ($per === 'year') {
            for ($m = 1; $m <= 12; $m++) $bars[] = [$thM[$m], (int) ($byKey[date('Y') . '-' . sprintf('%02d', $m)] ?? 0)];
        } else {
            for ($d = (int) $per - 1; $d >= 0; $d--) { $ts = strtotime("-$d days"); $bars[] = [date('j', $ts) . ' ' . $thM[(int) date('n', $ts)], (int) ($byKey[date('Y-m-d', $ts)] ?? 0)]; }
        }
        $barMax = max(1, ...array_column($bars, 1));
    }
    ?>
    <?php if ($todo): ?>
    <div class="adm-head"><div><h2>งานที่ต้องทำ</h2><p><?= $todoN ? 'มีงานรอคุณ ' . $todoN . ' รายการ' : 'ไม่มีงานค้าง เรียบร้อยดี' ?></p></div></div>
    <div class="todo-grid">
      <?php foreach ($todo as [$k, $label, $href, $cnt]): ?>
        <a class="todo-card<?= $cnt ? ' is-due' . (in_array($k, ['orders', 'emails'], true) ? ' is-bad' : '') : '' ?>" href="<?= e($href) ?>">
          <span class="todo-ico"><?= $ico($k) ?></span>
          <span class="todo-label"><?= e($label) ?></span>
          <strong class="todo-n"><?= $cnt ?: '✓' ?></strong>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($can('orders_view')): ?>
    <div class="adm-head"><div><h2>ยอดขาย</h2><p>นับเฉพาะคำสั่งซื้อที่ชำระแล้ว ตามวันที่ชำระ</p></div>
      <nav class="period-tabs" data-swap aria-label="ช่วงเวลา"><?php foreach ($periods as $pk => $pl): ?><a href="?p=<?= e((string) $pk) ?>"<?= $per === (string) $pk ? ' class="active" aria-current="true"' : '' ?>><?= e($pl) ?></a><?php endforeach; ?></nav></div>
    <div class="kpi-row">
      <div class="kpi-card is-dark"><span>ยอดขาย <?= e($periods[$per]) ?></span><strong>฿<?= number_format($kpi['gmv'] / 100, 2) ?></strong><small><?= number_format((int) $kpi['n']) ?> คำสั่งซื้อ</small></div>
      <div class="kpi-card"><span>รายได้เว็บ <?= e($periods[$per]) ?></span><strong>฿<?= number_format($kpi['fee'] / 100, 2) ?></strong><small>ค่าธรรมเนียม + สินค้าของเว็บ</small></div>
      <div class="kpi-card"><span>เฉลี่ยต่อคำสั่งซื้อ</span><strong>฿<?= number_format($kpi['n'] ? $kpi['gmv'] / $kpi['n'] / 100 : 0, 2) ?></strong><small>ช่วง<?= e($periods[$per]) ?></small></div>
      <?php if ($can('payouts')): ?><a class="kpi-card" href="<?= e(url('admin/payouts.php')) ?>"><span>ค้างโอนให้ผู้ขาย</span><strong>฿<?= number_format($ov['unpaid_sellers'] / 100, 2) ?></strong><small>โอนแล้ว ฿<?= number_format($ov['paid_sellers'] / 100, 2) ?></small></a><?php endif; ?>
    </div>
    <figure class="sales-chart" aria-label="กราฟยอดขาย<?= e($periods[$per]) ?>">
      <div class="sales-bars<?= count($bars) > 12 ? ' is-dense' : '' ?>">
        <?php foreach ($bars as $i => [$bl, $bv]): ?>
          <div class="sales-bar" title="<?= e($bl) ?>: ฿<?= number_format($bv / 100, 2) ?>"><span style="height: <?= max($bv ? 3 : 0, round($bv / $barMax * 100)) ?>%"></span><em<?= count($bars) > 12 && $i % 5 !== (count($bars) - 1) % 5 ? ' class="is-hidden"' : '' ?>><?= e($bl) ?></em></div>
        <?php endforeach; ?>
      </div>
      <figcaption class="muted small">สูงสุด ฿<?= number_format($barMax / 100, 2) ?> ต่อ<?= $per === 'year' ? 'เดือน' : 'วัน' ?> — ชี้ที่แท่งเพื่อดูยอด</figcaption>
    </figure>
    <?php endif; ?>

    <div class="adm-head"><div><h2>ภาพรวมทั้งระบบ</h2><p>ตัวเลขทั้งหมดของเว็บไซต์ — กดการ์ดเพื่อดูรายละเอียด</p></div></div>
    <div class="ov-grid">
      <?php if ($can('users_view')): ?><a class="ov-card" href="<?= e(url('admin/users.php')) ?>"><span class="ov-ico"><?= $ico('users') ?></span><span class="ov-label">ผู้ใช้</span><strong><?= $n($stats['users']) ?></strong>
        <span class="ov-sub">ลูกค้า <?= $n($ov['customers']) ?> · นักบัญชี <?= $n($ov['accountants']) ?> · แอดมิน <?= $n($ov['admins']) ?> · ใหม่ 7 วัน <?= $n($ov['new_users']) ?></span></a><?php endif; ?>
      <?php if ($can('users_view')): ?><a class="ov-card" href="<?= e(url('admin/users.php?side=accountant')) ?>"><span class="ov-ico"><?= $ico('sellers') ?></span><span class="ov-label">ผู้ให้บริการ (ยืนยันตัวตน)</span><strong><?= $n($ov['providers']) ?></strong>
        <span class="ov-sub">รับฟรีแลนซ์ <?= $n($ov['freelancers']) ?> · หางานประจำ <?= $n($ov['fulltimers']) ?></span></a><?php endif; ?>
      <?php if ($can('offices_verify')): ?><a class="ov-card" href="?tab=accountants"><span class="ov-ico"><?= $ico('accountants') ?></span><span class="ov-label">สำนักงานในทำเนียบ</span><strong><?= $n($ov['offices']) ?></strong>
        <span class="ov-sub">ยืนยันแล้ว <?= $n($ov['offices_verified']) ?> · รีวิว <?= $n($ov['reviews']) ?></span></a>
      <div class="ov-card"><span class="ov-ico"><?= $ico('messages') ?></span><span class="ov-label">คำขอติดต่อนักบัญชี</span><strong><?= $n($ov['leads']) ?></strong>
        <span class="ov-sub">ยังไม่ได้ติดต่อกลับ <?= $n($ov['leads_new']) ?></span></div><?php endif; ?>
      <?php if ($can('products_manage', 'products_review')): ?><a class="ov-card" href="<?= e(url('admin/products.php')) ?>"><span class="ov-ico"><?= $ico('allproducts') ?></span><span class="ov-label">สินค้า</span><strong><?= $n($ov['products_all']) ?></strong>
        <span class="ov-sub">วางขาย <?= $n($stats['products']) ?> · รอตรวจ <?= count($pending) ?> · ซ่อน <?= $n($ov['products_hidden']) ?></span></a><?php endif; ?>
      <?php if ($can('orders_view')): ?><a class="ov-card" href="?tab=orders"><span class="ov-ico"><?= $ico('orders') ?></span><span class="ov-label">คำสั่งซื้อ</span><strong><?= $n($ov['orders_all']) ?></strong>
        <span class="ov-sub">ชำระแล้ว <?= $n($stats['orders']) ?> · คืนเงิน <?= $n($ov['orders_refunded']) ?></span></a>
      <a class="ov-card ov-money" href="?tab=orders"><span class="ov-ico"><?= $ico('overview') ?></span><span class="ov-label">ยอดขายรวม (บาท)</span><strong><?= number_format($stats['gmv'] / 100, 2) ?></strong>
        <span class="ov-sub">รายได้เว็บ (ค่าธรรมเนียม + สินค้าของเว็บ) ฿<?= number_format($stats['revenue'] / 100, 2) ?></span></a>
      <?php if ($can('payouts')): ?><a class="ov-card ov-money" href="<?= e(url('admin/payouts.php')) ?>"><span class="ov-ico"><?= $ico('payouts') ?></span><span class="ov-label">ค้างโอนให้ผู้ขาย (บาท)</span><strong><?= number_format($ov['unpaid_sellers'] / 100, 2) ?></strong>
        <span class="ov-sub">โอนแล้วทั้งหมด ฿<?= number_format($ov['paid_sellers'] / 100, 2) ?></span></a><?php endif; endif; ?>
    </div>

    <div class="ov-panels">
      <?php if ($can('users_view')): ?><section class="ov-panel">
        <div class="ov-panel-h"><h3>สมัครล่าสุด</h3><a class="pill-link" href="<?= e(url('admin/users.php')) ?>">ดูทั้งหมด</a></div>
        <?php foreach ($recentUsers as $r): $rs = Auth::side($r); ?>
          <a class="ov-row" href="<?= e(url('admin/user.php?id=' . (int) $r['id'])) ?>">
            <span class="ov-av" aria-hidden="true"><?= e(mb_substr($r['display_name'], 0, 1)) ?></span>
            <span class="ov-main"><strong><?= e($r['display_name']) ?></strong><span><?= e(Auth::loginName($r['email'])) ?> · <?= e(thai_date($r['created_at'])) ?></span></span>
            <span class="role-chip role-<?= e($rs) ?>"><?= e(Auth::SIDES[$rs]['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </section><?php endif; ?>
      <?php if ($can('orders_view')): ?><section class="ov-panel">
        <div class="ov-panel-h"><h3>คำสั่งซื้อล่าสุด</h3><a class="pill-link" href="?tab=orders">ดูทั้งหมด</a></div>
        <?php if (!$recentOrders): ?><p class="ov-empty">ยังไม่มีคำสั่งซื้อ</p><?php endif; ?>
        <?php foreach ($recentOrders as $r): ?>
          <a class="ov-row" href="<?= e(url('admin/user.php?id=' . (int) $r['uid'])) ?>">
            <span class="ov-main"><strong><?= e(Shop::baht($r['total_satang'])) ?> · <?= e($r['display_name']) ?></strong><span class="mono"><?= e($r['order_no']) ?></span></span>
            <span class="badge status-<?= e($r['status']) ?>"><?= e($statusTh[$r['status']] ?? $r['status']) ?></span>
          </a>
        <?php endforeach; ?>
      </section><?php endif; ?>
      <?php if ($can('offices_verify')): ?><section class="ov-panel">
        <div class="ov-panel-h"><h3>คำขอติดต่อล่าสุด</h3></div>
        <?php if (!$recentLeads): ?><p class="ov-empty">ยังไม่มีคำขอติดต่อ</p><?php endif; ?>
        <?php foreach ($recentLeads as $r): ?>
          <a class="ov-row" href="<?= e(url('admin/user.php?id=' . (int) $r['user_id'])) ?>">
            <span class="ov-main"><strong><?= e($r['name']) ?> → <?= e($r['office_name']) ?></strong><span><?= $r['source'] === 'tax_calculator' ? 'จากโปรแกรมคำนวณภาษี' : 'จากทำเนียบ' ?> · <?= e(thai_date($r['created_at'])) ?></span></span>
            <span class="badge"><?= e(['new' => 'ใหม่', 'contacted' => 'ติดต่อแล้ว', 'closed' => 'ปิดงาน'][$r['status']] ?? $r['status']) ?></span>
          </a>
        <?php endforeach; ?>
      </section><?php endif; ?>
      <?php if ($can('audit')): $acts = AdminLog::recent(null, '', 8); ?><section class="ov-panel">
        <div class="ov-panel-h"><h3>ความเคลื่อนไหวของทีมงาน</h3><a class="pill-link" href="<?= e(url('admin/audit.php')) ?>">ดูทั้งหมด</a></div>
        <?php if (!$acts): ?><p class="ov-empty">ยังไม่มีรายการ</p><?php endif; ?>
        <?php foreach ($acts as $r): ?>
          <div class="ov-row">
            <span class="ov-av" aria-hidden="true"><?= e(mb_substr((string) ($r['display_name'] ?? '?'), 0, 1)) ?></span>
            <span class="ov-main"><strong><?= e($r['display_name'] ?? 'ผู้ใช้ที่ถูกลบ') ?></strong><span><?= e(AdminLog::label($r['action'])) ?> · <?= e(thai_date($r['created_at'])) ?> <?= e(substr($r['created_at'], 11, 5)) ?></span></span>
          </div>
        <?php endforeach; ?>
      </section><?php endif; ?>
    </div>
  <?php elseif ($tab === 'products'): ?>
    <div class="adm-head is-title"><?= $admTitleIcon() ?><div><h2>สินค้ารอตรวจ</h2><p>ตรวจไฟล์และรายละเอียดก่อนเผยแพร่ ผู้ขายจะได้รับอีเมลแจ้งผลทุกครั้ง</p></div></div>
    <?php if (!$pending): ?>
      <div class="adm-empty"><span class="dash-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M5 12l5 5L20 7"/></svg></span><p>ไม่มีสินค้ารอตรวจ</p></div>
    <?php endif; ?>
    <?php foreach ($pending as $p): $f = Database::pdo()->query('SELECT * FROM product_files WHERE product_id = ' . (int) $p['id'] . ' ORDER BY version DESC LIMIT 1')->fetch(); ?>
      <div class="adm-review">
        <span class="recent-ext"><?= e(strtoupper($f ? (pathinfo((string) $f['file_name'], PATHINFO_EXTENSION) ?: 'FILE') : '—')) ?></span>
        <div class="adm-review-body">
          <a class="adm-review-title title-link" href="<?= e(url('product.php?slug=' . rawurlencode($p['slug']))) ?>" target="_blank"><?= e($p['title']) ?></a>
          <div class="adm-meta"><span><?= e($p['category_name'] ?? '-') ?></span><span class="adm-price"><?= e(Shop::baht($p['price_satang'])) ?></span><span>ส่งเมื่อ <?= e($p['submitted_at'] ? thai_date($p['submitted_at']) : '-') ?></span></div>
          <div class="small adm-line">ผู้ขาย: <strong><?= e($p['seller_name']) ?></strong> <span class="muted">(<?= e($p['seller_email']) ?>)</span> <?= $p['seller_verified'] ? '<span class="badge status-approved">ตรวจแล้ว</span>' : '<span class="badge status-pending">ยังไม่ตรวจ</span>' ?></div>
          <?php if ($f): ?>
            <div class="small adm-line">ไฟล์: <a class="pill-link is-file" href="<?= e(url('download.php?product=' . (int) $p['id'])) ?>" title="ดาวน์โหลดไฟล์"><?= e($f['file_name']) ?></a> <span class="muted"><?= e(Uploads::humanSize((int) $f['size_bytes'])) ?></span>
              <?php if ($p['has_macro']): ?><span class="badge status-pending">มี Macro — ตรวจโค้ด VBA ก่อนอนุมัติ</span><?php endif; ?>
              <span class="badge status-<?= $f['scan_status'] === 'infected' ? 'rejected' : ($f['scan_status'] === 'clean' ? 'approved' : 'pending') ?>">สแกนไวรัส: <?= e(Scanner::STATUS_TH[$f['scan_status']] ?? $f['scan_status']) ?><?= $f['scan_status'] === 'infected' && $f['scan_detail'] ? ' (' . e($f['scan_detail']) . ')' : '' ?></span>
              <?php if ($f['scan_status'] === 'pending' && !Scanner::enabled()): ?><span class="muted">— ยังไม่ได้ติดตั้ง ClamAV ควรเปิดไฟล์ตรวจเองในเครื่องที่มีแอนตี้ไวรัส</span><?php endif; ?></div>
            <div class="muted small mono adm-hash"><?= e((string) $f['mime']) ?> · SHA-256: <?= e((string) $f['sha256']) ?></div>
          <?php endif; ?>
          <div class="admin-actions">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="file" value="<?= (int) ($f['id'] ?? 0) ?>"><button class="btn btn-primary" name="action" value="approve">อนุมัติ</button></form>
            <form method="post" class="reject-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
              <input type="text" name="reason" placeholder="เหตุผลที่ไม่อนุมัติ (ผู้ขายจะเห็น)" aria-label="เหตุผลที่ไม่อนุมัติ" maxlength="500" required>
              <button class="btn btn-ghost set-danger-link" name="action" value="reject">ไม่อนุมัติ</button></form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>

  <?php elseif ($tab === 'sellers'): $rows = $pdo->query('SELECT s.*, u.email, u.display_name FROM seller_accounts s JOIN users u ON u.id = s.user_id ORDER BY s.created_at DESC LIMIT 200')->fetchAll(); ?>
    <div class="adm-head is-title"><?= $admTitleIcon() ?><div><h2>ผู้ขาย</h2><p>ตรวจชื่อบัญชีธนาคารให้ตรงกับชื่อและเลขผู้เสียภาษีก่อนยืนยัน — ระบบจะโอนรายได้ให้เฉพาะผู้ขายที่ยืนยันแล้ว</p></div></div>
    <?php if (!$rows): ?><div class="adm-empty"><p>ยังไม่มีผู้ขายลงทะเบียนบัญชีรับเงิน</p></div><?php else: ?>
    <div class="adm-table adm-cards table-wrap"><table class="data">
      <thead><tr><th>ผู้ขาย</th><th>ชื่อตามบัญชี</th><th>เลขผู้เสียภาษี</th><th>บัญชี</th><th>สถานะ</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td><strong><?= e($r['display_name']) ?></strong><div class="muted small"><?= e($r['email']) ?></div></td><td><?= e($r['legal_name']) ?></td>
          <td class="mono"><?= e($r['tax_id']) ?></td><td><?= Shop::bankBadge((string) $r['bank_code']) ?><div class="mono small adm-acct"><?= e($r['bank_account']) ?></div></td>
          <td><form method="post"><?= csrf_field() ?><input type="hidden" name="tab" value="sellers"><input type="hidden" name="id" value="<?= (int) $r['user_id'] ?>">
            <button class="btn btn-sm <?= $r['verified'] ? 'btn-verified' : 'btn-outline' ?>" name="action" value="verify_seller"
              data-confirm-title="<?= $r['verified'] ? 'ยกเลิกการยืนยันผู้ขาย' : 'ยืนยันผู้ขาย' ?>" data-confirm-ok="<?= $r['verified'] ? 'ยกเลิกการยืนยัน' : 'ยืนยันผู้ขาย' ?>"
              data-confirm="<?= e($r['verified'] ? 'ยกเลิกสถานะ “ตรวจแล้ว” ของ ' . ($r['legal_name'] ?: $r['display_name']) . '? ผู้ขายจะยังไม่ได้รับเงินจนกว่าจะยืนยันใหม่' : 'ยืนยันว่าตรวจข้อมูลผู้ขาย ' . ($r['legal_name'] ?: $r['display_name']) . ' แล้ว — ชื่อ เลขผู้เสียภาษี และบัญชีธนาคารถูกต้องตรงกัน?') ?>"><?= $r['verified'] ? '✓ ตรวจแล้ว' : 'ยืนยันตัวตน' ?></button></form></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>

  <?php elseif ($tab === 'accountants'):
      $q = str_limit(input('q'), 100);
      // "รอตรวจ" นับแบบเดียวกับตัวเลขในเมนูซ้าย (admin_nav.php)
      $hasLic = "(COALESCE(a.license_cpa, '') <> '' OR COALESCE(a.license_ta, '') <> '')";
      $ofcWhere = ['todo' => "a.is_verified = 0 AND $hasLic", 'verified' => 'a.is_verified = 1', 'nolic' => "a.is_verified = 0 AND NOT $hasLic"];
      $state = isset($ofcWhere[input('state')]) ? input('state') : '';
      $page = max(1, (int) input('page', '1'));
      $per = 50;
      $where = $state === '' ? '1=1' : $ofcWhere[$state];
      $args = [];
      if ($q !== '') {
          $where .= ' AND (LOWER(a.office_name) LIKE ? OR LOWER(u.email) LIKE ? OR a.province LIKE ? OR p.national_id LIKE ? OR CONCAT(p.first_name, " ", p.last_name) LIKE ? OR a.license_cpa LIKE ? OR a.license_ta LIKE ?)';
          $args = array_fill(0, 7, '%' . addcslashes(mb_strtolower($q), '%_\\') . '%');
      }
      $from = "FROM accountant_profiles a JOIN users u ON u.id = a.user_id LEFT JOIN provider_profiles p ON p.user_id = a.user_id WHERE $where";
      $st = $pdo->prepare("SELECT COUNT(*) $from");
      $st->execute($args);
      $total = (int) $st->fetchColumn();
      $pages = max(1, (int) ceil($total / $per));
      $page = min($page, $pages);   // ยืนยันรายการสุดท้ายของหน้า → รายการลดลง ให้ถอยมาหน้าที่ยังมี
      $st = $pdo->prepare("SELECT a.*, u.email, u.avatar_url, p.title pv_title, p.first_name pv_first, p.last_name pv_last, p.national_id pv_id, p.work_type pv_work
          $from ORDER BY a.created_at DESC, a.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
      $st->execute($args);
      $rows = $st->fetchAll();
      $cnt = $pdo->query("SELECT COUNT(*) total, COALESCE(SUM({$ofcWhere['todo']}), 0) todo, COALESCE(SUM({$ofcWhere['verified']}), 0) verified, COALESCE(SUM({$ofcWhere['nolic']}), 0) nolic FROM accountant_profiles a")->fetch();
      $link = fn(array $over) => url('admin/') . '?' . http_build_query(array_filter($over + ['tab' => 'accountants', 'state' => $state, 'q' => $q]));
      $back = $link(['page' => $page > 1 ? $page : null]); ?>
    <div class="adm-head is-title"><?= $admTitleIcon() ?><div><h2>สำนักงานบัญชี</h2><p>ตรวจตัวตนและเลขใบอนุญาตก่อนยืนยัน (CPA กับสภาวิชาชีพบัญชี, TA กับกรมสรรพากร) ยืนยันแล้วป้ายจะขึ้นในทำเนียบทันที · ถ้าเจ้าของแก้เลขใบอนุญาตภายหลัง ต้องตรวจใหม่</p></div></div>
    <div class="users-bar">
      <nav class="adm-subtabs live-tabs" aria-label="กรองตามสถานะ">
        <?php foreach (['' => ['ทั้งหมด', $cnt['total']], 'todo' => ['รอตรวจ', $cnt['todo']], 'verified' => ['ยืนยันแล้ว', $cnt['verified']], 'nolic' => ['ไม่มีใบอนุญาต', $cnt['nolic']]] as $k => [$label, $n]): ?>
          <a href="<?= e($link(['state' => $k])) ?>"<?= $state === $k ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?> <span class="users-n"><?= number_format((int) $n) ?></span></a>
        <?php endforeach; ?>
      </nav>
      <form method="get" class="adm-search" id="live-search">
        <input type="hidden" name="tab" value="accountants"><input type="hidden" name="state" value="<?= e($state) ?>">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="สำนักงาน ชื่อ อีเมล หรือเลขใบอนุญาต" aria-label="ค้นหาด้วยชื่อสำนักงาน ชื่อผู้ให้บริการ อีเมล จังหวัด เลขบัตรประชาชน หรือเลขใบอนุญาต">
        <button class="btn btn-primary btn-sm">ค้นหา</button>
      </form>
    </div>
    <p class="muted small live-found" role="status"><?= $q !== '' ? 'พบ ' . number_format($total) . ' สำนักงาน' : '' ?></p>
    <div id="live-results" tabindex="-1">
    <?php if (!$rows): ?><div class="adm-empty"><p><?= $q !== '' ? 'ไม่พบสำนักงานตามเงื่อนไขนี้' : ($state === 'todo' ? 'ไม่มีสำนักงานรอตรวจ' : 'ยังไม่มีสำนักงานบัญชี') ?></p></div><?php else: ?>
    <div class="adm-table adm-cards table-wrap"><table class="data list-table ofc-table">
      <thead><tr><th>สำนักงาน</th><th>ผู้ให้บริการ (ไม่เปิดเผย)</th><th>ใบอนุญาต</th><th>แพ็กเกจ</th><th>ยืนยันตัวตน</th></tr></thead>
      <tbody><?php foreach ($rows as $r): $ok = (bool) $r['is_verified']; ?>
        <tr><td><div class="users-who"><?= avatar_html(['display_name' => $r['office_name'], 'avatar_url' => $r['avatar_url']], 'set-avatar-sm') ?><div><a class="title-link" href="<?= e(url('accountant.php?slug=' . rawurlencode($r['slug']))) ?>" target="_blank"><strong><?= e($r['office_name']) ?></strong></a>
            <div class="muted small"><?= e($r['province']) ?> · <?= e($r['email']) ?></div></div></div></td>
          <td><?php if ($r['pv_id']): ?><?= e($r['pv_title'] . $r['pv_first'] . ' ' . $r['pv_last']) ?><div class="muted small"><?= e($r['pv_id']) ?> · <?= e(Providers::workLabel($r['pv_work'])) ?></div><?php else: ?><span class="muted small">ยังไม่กรอก</span><?php endif; ?></td>
          <td><?php foreach (['CPA' => $r['license_cpa'], 'TA' => $r['license_ta']] as $lk => $lv): if ((string) $lv !== ''): ?><div class="ofc-lic"><span><?= $lk ?></span> <?= e($lv) ?></div><?php endif; endforeach; ?></td>
          <td><form method="post"><?= csrf_field() ?><input type="hidden" name="tab" value="accountants"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="action" value="plan"><input type="hidden" name="back" value="<?= e($back) ?>">
            <select name="plan" class="adm-select" data-autosubmit data-current="<?= e($r['plan']) ?>" aria-label="แพ็กเกจของ <?= e($r['office_name']) ?>"
              data-confirm-change="เปลี่ยนแพ็กเกจของ “<?= e($r['office_name']) ?>” จาก {from} เป็น {to}?" data-confirm-title="เปลี่ยนแพ็กเกจ" data-confirm-ok="เปลี่ยนแพ็กเกจ"><?php foreach (['free', 'pro', 'premium'] as $pl): ?><option value="<?= $pl ?>"<?= $pl === $r['plan'] ? ' selected' : '' ?>><?= ucfirst($pl) ?></option><?php endforeach; ?></select>
            <noscript><button class="btn btn-ghost btn-sm">บันทึก</button></noscript></form></td>
          <td><form method="post" class="ofc-verify"><?= csrf_field() ?><input type="hidden" name="tab" value="accountants"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
            <?php if ($ok): ?><span class="ofc-ok">✓ ยืนยันแล้ว</span><?php endif; ?>
            <button class="btn btn-sm <?= $ok ? 'btn-ghost' : 'btn-outline' ?>" name="action" value="verify_accountant"
              data-confirm-title="<?= $ok ? 'ยกเลิกการยืนยันสำนักงาน' : 'ยืนยันสำนักงาน' ?>" data-confirm-ok="<?= $ok ? 'ยกเลิกการยืนยัน' : 'ยืนยันสำนักงาน' ?>"
              data-confirm="<?= e($ok ? 'ยกเลิกการยืนยันของ “' . $r['office_name'] . '”? ป้ายยืนยันและ CPA/TA จะหายจากหน้าทำเนียบ' : 'ยืนยันสำนักงาน “' . $r['office_name'] . '” แล้ว — ตรวจเลขใบอนุญาตและตัวตนถูกต้อง? ป้ายยืนยันจะแสดงในหน้าทำเนียบทันที') ?>"><?= $ok ? 'ยกเลิก' : 'ยืนยันตัวตน' ?></button></form></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php if ($pages > 1): ?>
      <nav class="pager" aria-label="หน้า"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e($link(['page' => $i > 1 ? $i : null])) ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a><?php endfor; ?></nav>
    <?php endif; ?>
    <?php endif; ?>
    </div>

  <?php elseif ($tab === 'emails'):
      $mf = in_array(input('status'), ['queued', 'sending', 'sent', 'failed'], true) ? input('status') : null;
      $st = $pdo->prepare('SELECT id, to_email, template, subject, status, attempts, last_error, created_at, sent_at FROM email_outbox' . ($mf ? ' WHERE status = ?' : '') . ' ORDER BY id DESC LIMIT 200');
      $st->execute($mf ? [$mf] : []);
      $rows = $st->fetchAll();
      $view = (int) input('view');
      $driver = $GLOBALS['config']['mail']['driver']; ?>
    <div class="adm-head is-title"><?= $admTitleIcon() ?>
      <div><h2>อีเมล</h2>
        <p>วิธีส่ง: <strong><?= e($driver === 'log' ? 'บันทึกลงไฟล์' : $driver) ?></strong><?= $driver === 'log' ? ' — โหมดทดสอบ ไม่ได้ส่งอีเมลจริง (ดูเนื้อหาได้ที่นี่ และไฟล์ใน storage/mail/)' : ' — ส่งผ่าน ' . e($GLOBALS['config']['mail']['smtp']['host']) ?>
          · จาก <?= e($GLOBALS['config']['mail']['from_email']) ?></p></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="tab" value="emails">
        <button class="btn btn-outline" name="action" value="mail_process">ส่งอีเมลที่ค้างในคิวตอนนี้</button></form>
    </div>
    <div class="adm-filters" data-swap>
      <a href="?tab=emails" class="chip <?= $mf ? '' : 'active' ?>">ทั้งหมด</a>
      <?php foreach (['queued' => 'รอส่ง', 'sent' => 'ส่งแล้ว', 'failed' => 'ล้มเหลว'] as $k => $label): ?>
        <a href="?tab=emails&status=<?= $k ?>" class="chip <?= $mf === $k ? 'active' : '' ?> <?= $k === 'failed' && !empty($mailStats['failed']) ? 'is-alert' : '' ?>"><?= $label ?> <?= (int) ($mailStats[$k] ?? 0) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if ($view): ?>
      <div class="adm-preview"><iframe class="mail-preview" src="<?= e(url('admin/email.php?id=' . $view)) ?>" title="ตัวอย่างอีเมล" sandbox="allow-popups allow-popups-to-escape-sandbox"></iframe></div>
    <?php endif; ?>
    <?php if (!$rows): ?><div class="adm-empty"><p>ไม่มีอีเมล</p></div><?php else: ?>
    <div class="adm-table adm-cards table-wrap"><table class="data mail-table">
      <thead><tr><th>#</th><th>ถึง</th><th>เรื่อง</th><th>สถานะ</th><th>เวลา</th><th></th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr class="<?= $view === (int) $r['id'] ? 'hit' : '' ?>">
          <td class="muted"><?= (int) $r['id'] ?></td><td class="small"><?= e($r['to_email']) ?></td>
          <td><span title="<?= e($r['template']) ?>"><?= e($r['subject']) ?></span>
            <?php if ($r['last_error']): ?><div class="error small"><?= e($r['last_error']) ?></div><?php endif; ?></td>
          <td><span class="badge status-<?= e(['sent' => 'paid', 'queued' => 'pending', 'sending' => 'pending', 'failed' => 'failed'][$r['status']]) ?>"><?= e(['sent' => 'ส่งแล้ว', 'queued' => 'รอส่ง', 'sending' => 'กำลังส่ง', 'failed' => 'ล้มเหลว'][$r['status']]) ?></span>
            <?php if ($r['attempts'] > 1): ?><div class="muted small">ลอง <?= (int) $r['attempts'] ?> ครั้ง</div><?php endif; ?></td>
          <td class="small nowrap"><?= e(date('d/m H:i', strtotime($r['sent_at'] ?? $r['created_at']))) ?></td>
          <td class="actions"><a data-swap class="btn btn-sm btn-ghost" href="?tab=emails<?= $mf ? '&status=' . $mf : '' ?>&view=<?= (int) $r['id'] ?>">ดู</a>
            <?php if ($r['status'] === 'failed'): ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="tab" value="emails"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-sm btn-ghost" name="action" value="mail_retry">ส่งใหม่</button></form>
            <?php endif; ?></td>
        </tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>

  <?php else:
      // แปลเฉพาะ 2 คำแรก (ผู้ให้บริการ/วิธีจ่าย/สถานะ) ที่เหลือเป็นเลขอ้างอิง
      $payWord = ['mock' => 'จำลอง', 'promptpay' => 'พร้อมเพย์', 'card' => 'บัตร', 'free' => 'ฟรี', 'pending' => 'รอชำระ', 'successful' => 'สำเร็จ', 'failed' => 'ไม่สำเร็จ', 'expired' => 'หมดอายุ', 'reversed' => 'ยกเลิกแล้ว', 'duplicate' => 'จ่ายซ้ำ', 'refunded' => 'คืนเงินแล้ว'];
      $payTh = fn(string $line) => implode(' ', array_map(fn($w) => $payWord[$w] ?? $w, explode(' ', $line, 3)));
      $dups = $pdo->query("SELECT a.*, o.order_no, u.email FROM payment_attempts a JOIN orders o ON o.id = a.order_id JOIN users u ON u.id = o.buyer_id WHERE a.status = 'duplicate' ORDER BY a.id DESC")->fetchAll();
      // Opn คืนเงินพร้อมเพย์ไม่ได้ ต้องโอนคืนเอง
      $refunded = fn(string $method) => $method === 'promptpay' ? 'โอนเงินคืนเข้าบัญชีลูกค้าแล้ว?' : 'คืนเงินลูกค้าใน Opn Dashboard แล้ว?';
      $rows = $pdo->query("SELECT o.*, u.email,
            (SELECT COUNT(*) FROM payout_items pi JOIN order_items oi ON oi.id = pi.order_item_id WHERE oi.order_id = o.id) AS in_payout,
            (SELECT GROUP_CONCAT(CONCAT(a.method, ' ', a.status, ' ', a.charge_id) ORDER BY a.id SEPARATOR '\n') FROM payment_attempts a WHERE a.order_id = o.id) AS attempts,
            (SELECT CONCAT(p.provider, ' ', COALESCE(p.method, ''), ' ', COALESCE(p.provider_ref, '')) FROM payments p WHERE p.order_id = o.id AND p.status = 'successful' LIMIT 1) AS paid_by,
            (SELECT p.method FROM payments p WHERE p.order_id = o.id AND p.status = 'successful' LIMIT 1) AS paid_method
          FROM orders o JOIN users u ON u.id = o.buyer_id ORDER BY o.id DESC LIMIT 200")->fetchAll(); ?>
    <div class="adm-head is-title"><?= $admTitleIcon() ?><div><h2>คำสั่งซื้อ</h2><p>200 รายการล่าสุด — คืนเงินจริงก่อน แล้วจึงกดบันทึกที่นี่ บัตรคืนที่ Opn Dashboard ส่วนพร้อมเพย์คืนผ่าน Opn ไม่ได้ ต้องโอนคืนเข้าบัญชีลูกค้าเอง</p></div></div>
    <?php if ($dups): ?>
      <div class="alert alert-error"><strong>มีรายการที่ต้องคืนเงิน <?= count($dups) ?> รายการ</strong> (ลูกค้าจ่ายซ้ำ หรือจ่ายหลังยกเลิกคำสั่งซื้อ)
        <?php foreach ($dups as $d): ?><br><?= e($d['order_no']) ?> · <?= e(Shop::baht($d['amount_satang'])) ?> · <span class="mono"><?= e($d['charge_id']) ?></span> · <?= e($d['email']) ?> · <?= $d['method'] === 'promptpay' ? 'พร้อมเพย์: โอนคืนเข้าบัญชีลูกค้า' : 'บัตร: คืนที่ Opn Dashboard → Charges' ?>
          <?php if ($can('orders_refund')): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="tab" value="orders"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
            <button class="btn btn-sm btn-ghost" name="action" value="attempt_refunded" data-confirm="<?= e($refunded($d['method'])) ?>">คืนเงินแล้ว</button></form><?php endif; endforeach; ?></div>
    <?php endif; ?>
    <?php $repeats = [];
      foreach (Shop::repeatPurchases() as $r) $repeats[$r['order_id']][] = $r;
      if ($repeats): ?>
      <div class="alert alert-error"><strong>ลูกค้าจ่ายซื้อไฟล์เดิมซ้ำ <?= count($repeats) ?> คำสั่งซื้อ</strong> — คืนเงินทั้งคำสั่งซื้อ ลูกค้ายังดาวน์โหลดไฟล์จากคำสั่งซื้อแรกได้ ระหว่างนี้พักเงินผู้ขายไว้
        <?php foreach ($repeats as $oid => $its): $r = $its[0]; ?><br><?= e($r['order_no']) ?> · <?= e(implode(', ', array_column($its, 'title'))) ?> · <?= e(Shop::baht($r['total_satang'])) ?> · <?= e($r['email']) ?> · <?= $r['method'] === 'promptpay' ? 'พร้อมเพย์: โอนคืนเข้าบัญชีลูกค้า' : 'บัตร: คืนที่ Opn Dashboard → Charges' ?>
          <?php if ((int) $r['order_size'] > count($its)): ?> · <strong>มีไฟล์อื่นที่ไม่ซ้ำด้วย ให้ลูกค้าสั่งใหม่หลังคืนเงิน</strong><?php endif; ?>
          <?php if ($r['order_in_payout']): ?> · อยู่ในรอบโอนผู้ขายแล้ว
          <?php elseif ($can('orders_refund')): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="tab" value="orders"><input type="hidden" name="id" value="<?= (int) $oid ?>">
            <button class="btn btn-sm btn-ghost" name="action" value="order_refund" data-confirm="<?= e($refunded((string) $r['method'])) ?> ระบบจะบันทึกว่าคืนเงินทั้งคำสั่งซื้อ">คืนเงินแล้ว</button></form><?php endif; endforeach; ?></div>
    <?php endif; ?>
    <?php if ($undelivered = Shop::undelivered()): ?>
      <div class="alert alert-error"><strong>ลูกค้าจ่ายแล้วแต่ไฟล์หาย <?= count($undelivered) ?> รายการ</strong> — นำไฟล์กลับมาหรือคืนเงินลูกค้า ระหว่างนี้รายได้ที่ยังไม่โอนจะพักไว้
        <?php foreach (array_slice($undelivered, 0, 20) as $u): ?><br><?= e($u['order_no']) ?> · <?= e($u['title']) ?> · <?= e($u['email']) ?><?= $u['in_payout'] ? ' · อยู่ในรอบโอนผู้ขายแล้ว' : '' ?><?php endforeach; ?>
        <?php if (count($undelivered) > 20): ?><br>และอีก <?= count($undelivered) - 20 ?> รายการ<?php endif; ?></div>
    <?php endif; ?>
    <?php if (!$rows): ?><div class="adm-empty"><p>ยังไม่มีคำสั่งซื้อ</p></div><?php else: ?>
    <div class="adm-table adm-cards table-wrap"><table class="data ord-table">
      <thead><tr><th>เลขที่ / วันที่</th><th>ผู้ซื้อ</th><th class="num">ยอด (บาท)</th><th>สถานะ</th><th>การชำระเงิน</th><th>ใบกำกับ</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td><span class="mono"><?= e($r['order_no']) ?></span><div class="muted small"><?= e(thai_date($r['created_at'])) ?></div><?php if (in_array($r['status'], ['paid', 'refunded'], true)): ?><div class="ord-receipt"><a class="pill-link is-out" href="<?= e(url('account/receipt.php?order=' . rawurlencode($r['order_no']))) ?>" target="_blank" rel="noopener">ใบเสร็จ</a></div><?php endif; ?></td><td class="small"><?= e($r['email']) ?></td><td class="num"><strong><?= number_format($r['total_satang'] / 100, 2) ?></strong></td>
          <td><span class="badge status-<?= e($r['status']) ?>"><?= e($statusTh[$r['status']] ?? $r['status']) ?></span>
            <?php if ($r['status'] === 'paid' && (int) $r['total_satang'] > 0): ?>
              <?php if ((int) $r['in_payout']): ?><div class="muted small">โอนให้ผู้ขายแล้ว</div>
              <?php elseif ($can('orders_refund')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="tab" value="orders"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-sm btn-ghost" name="action" value="order_refund" data-confirm="<?= e($refunded((string) $r['paid_method'])) ?> ระบบจะยกเลิกสิทธิ์ดาวน์โหลดของคำสั่งซื้อนี้">บันทึกคืนเงิน</button></form><?php endif; ?>
            <?php endif; ?></td>
          <td class="small"><?= e($payTh((string) $r['paid_by'])) ?><?php if ($r['attempts']): ?><div class="muted mono prewrap"><?= e(implode("\n", array_map($payTh, explode("\n", $r['attempts'])))) ?></div><?php endif; ?></td>
          <td class="small"><?= $r['invoice_tax_id'] ? e($r['invoice_name']) . '<br>' . e($r['invoice_tax_id']) : '-' ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
