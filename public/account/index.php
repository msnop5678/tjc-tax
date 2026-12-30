<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// บัญชีของฉัน: ภาพรวมของลูกค้า / นักบัญชี (แอดมินใช้หน้าหลังบ้านแทน)
$me = Auth::requireLogin();
if ($me['role'] === 'admin') redirect('admin/');
$uid = (int) $me['id'];
$side = Auth::side($me);
$isSeller = $side === 'accountant';
$profile = Accountants::findByUser($uid);
$counts = $profile ? Accountants::leadCounts((int) $profile['id']) : null;
$leads = $profile ? array_slice(Accountants::leads((int) $profile['id']), 0, 5) : [];
$purchases = Shop::purchases($uid);
$isNewCustomer = !$isSeller && !$purchases;   // ยังไม่เคยซื้อไฟล์: ชวนคำนวณภาษี/หานักบัญชีก่อน
$myProducts = $isSeller ? Shop::sellerProducts($uid) : [];
$liveProducts = count(array_filter($myProducts, fn($p) => $p['status'] === 'approved'));
$pendingProducts = count(array_filter($myProducts, fn($p) => $p['status'] === 'pending'));
$hasProvider = Providers::exists($uid);
$hasEmail = Auth::hasEmail($me['email']);
$emailPending = EmailVerification::pending($me);
$twoFa = TwoFactor::activeFor($me);
$m = fn(int $s) => number_format($s / 100, 2);

if ($isSeller) {
    $bal = Payouts::balances($uid);
    $seller = Shop::sellerAccount($uid);
    $st = Database::pdo()->prepare("SELECT COUNT(*) n, COALESCE(SUM(oi.seller_net_satang), 0) net FROM order_items oi JOIN orders o ON o.id = oi.order_id
        WHERE oi.seller_id = ? AND o.status = 'paid' AND o.paid_at >= NOW() - INTERVAL 30 DAY");
    $st->execute([$uid]);
    $sales30 = $st->fetch();
    // ขั้นตอนเริ่มต้นของนักบัญชี [ทำแล้ว?, ชื่อ, คำอธิบาย, ลิงก์, ปุ่ม]
    $steps = [
        [$hasEmail && !$emailPending, 'ยืนยันอีเมล', 'ใช้รับคำขอติดต่อและแจ้งเตือนการขาย', $hasEmail ? 'account/email.php' : 'account/email.php', $hasEmail ? 'ยืนยันอีเมล' : 'เพิ่มอีเมล'],
        [$hasProvider, 'ข้อมูลผู้ให้บริการ', 'ยืนยันตัวตน รูปแบบงาน และตำแหน่งที่ทำได้', 'account/provider.php', 'กรอกข้อมูล'],
        [(bool) $profile, 'ลงโปรไฟล์ในทำเนียบ', 'ให้ลูกค้าค้นหาเจอและส่งคำขอติดต่อ', 'account/profile.php', 'ลงโปรไฟล์'],
        [(bool) $seller, 'บัญชีรับเงิน', 'เลขผู้เสียภาษีและบัญชีธนาคารสำหรับรับรายได้', 'account/seller.php', 'เพิ่มบัญชี'],
        [(bool) $myProducts, 'ลงขายไฟล์แรก', 'ไฟล์ Excel / Template ที่คุณใช้ทำงานทุกวัน', 'account/product-edit.php', 'ลงขายไฟล์'],
    ];
    $stepsDone = count(array_filter(array_column($steps, 0)));
}
$leadStatus = ['new' => 'ใหม่', 'contacted' => 'ติดต่อแล้ว', 'closed' => 'ปิดงาน'];
$svg = fn(string $d, int $s = 20) => '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';

$pageTitle = 'บัญชีของฉัน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="adm-welcome acc-welcome">
  <?= avatar_html($me, 'acc-welcome-av') ?>
  <div class="adm-welcome-text">
    <span class="adm-welcome-eyebrow">บัญชีของฉัน · <?= e(thai_date(date('Y-m-d'))) ?></span>
    <h1>สวัสดี <?= e($me['display_name']) ?></h1>
    <p class="acc-welcome-meta">
      <span class="role-chip role-<?= e($side) ?>" title="<?= e(Auth::SIDES[$side]['desc']) ?>">บัญชี<?= e(Auth::SIDES[$side]['label']) ?></span>
      <span><?= e($hasEmail ? $me['email'] : 'ชื่อผู้ใช้: ' . Auth::loginName($me['email'])) ?></span>
      <?php if ($profile): ?><span class="badge live">มีสำนักงานในทำเนียบ</span><?php endif; ?>
    </p>
  </div>
  <div class="adm-welcome-actions">
    <?php if ($isSeller): ?>
      <a class="btn btn-primary" href="<?= e(url('account/product-edit.php')) ?>">+ ลงขายไฟล์</a>
      <?php if ($profile): ?><a class="btn btn-ghost" href="<?= e(url('accountant.php?slug=' . rawurlencode($profile['slug']))) ?>">ดูโปรไฟล์</a><?php endif; ?>
    <?php elseif ($isNewCustomer): ?>
      <a class="btn btn-primary" href="<?= e(url('tax-calculator.php')) ?>">คำนวณภาษี</a>
      <a class="btn btn-ghost" href="<?= e(url('shop.php')) ?>">เลือกซื้อไฟล์</a>
    <?php else: ?>
      <a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">เลือกซื้อไฟล์</a>
      <a class="btn btn-ghost" href="<?= e(url('tax-calculator.php')) ?>">คำนวณภาษี</a>
    <?php endif; ?>
    <?php if (Team::isStaff($me)): ?><a class="btn btn-ghost" href="<?= e(url('admin/')) ?>">หลังบ้าน</a><?php endif; ?>
  </div>
</section>

<div class="container">
  <?php if ($isSeller && $stepsDone < count($steps)): $pct = (int) round($stepsDone / count($steps) * 100); ?>
    <section class="acc-setup" aria-labelledby="setup-h">
      <div class="acc-setup-head">
        <div><h2 id="setup-h">เริ่มต้นใช้งานนักบัญชี</h2><p>ทำครบ <?= $stepsDone ?> จาก <?= count($steps) ?> ขั้นตอน — ยิ่งครบ ลูกค้ายิ่งเชื่อใจ</p></div>
        <div class="acc-setup-bar" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="ความคืบหน้า"><span style="width: <?= $pct ?>%"></span></div>
      </div>
      <ol class="acc-steps">
        <?php foreach ($steps as $i => [$done, $label, $desc, $href, $btn]): ?>
          <li class="<?= $done ? 'is-done' : '' ?>">
            <span class="acc-step-n" aria-hidden="true"><?= $done ? '✓' : $i + 1 ?></span>
            <span class="acc-step-text"><strong><?= e($label) ?></strong><span><?= $done ? 'เรียบร้อย' : e($desc) ?></span></span>
            <?php if (!$done): ?><a class="btn btn-ghost" href="<?= e(url($href)) ?>"><?= e($btn) ?></a><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>
  <?php endif; ?>

  <div class="kpi-row">
    <?php if ($isSeller): ?>
      <a class="kpi-card is-dark" href="<?= e(url('account/payouts.php')) ?>"><span>รายได้รอโอน</span><strong>฿<?= $m($bal['hold'] + $bal['available'] + $bal['processing']) ?></strong><small>พร้อมโอนรอบถัดไป ฿<?= $m($bal['available']) ?> · โอนแล้ว ฿<?= $m($bal['paid']) ?></small></a>
      <a class="kpi-card" href="<?= e(url('account/sales.php')) ?>"><span>ยอดขาย 30 วัน</span><strong>฿<?= $m((int) $sales30['net']) ?></strong><small><?= (int) $sales30['n'] ?> รายการ (หลังหักค่าธรรมเนียม)</small></a>
      <a class="kpi-card" href="<?= e(url('account/products.php')) ?>"><span>สินค้าวางขาย</span><strong><?= $liveProducts ?></strong><small><?= $pendingProducts ? 'รอตรวจ ' . $pendingProducts . ' รายการ' : 'ทั้งหมด ' . count($myProducts) . ' รายการ' ?></small></a>
      <?php if ($counts): ?><a class="kpi-card<?= $counts['new'] ? ' is-hot' : '' ?>" href="<?= e(url('account/leads.php')) ?>"><span>คำขอติดต่อใหม่</span><strong><?= (int) $counts['new'] ?></strong><small>ติดต่อแล้ว <?= (int) $counts['contacted'] ?> · ปิดงาน <?= (int) $counts['closed'] ?></small></a><?php endif; ?>
    <?php elseif ($isNewCustomer): ?>
      <a class="kpi-card is-dark" href="<?= e(url('tax-calculator.php')) ?>"><span>โปรแกรมคำนวณภาษี</span><strong>ฟรี</strong><small>ภาษีเงินได้บุคคลธรรมดา ปีล่าสุด</small></a>
      <a class="kpi-card" href="<?= e(url('accountants.php')) ?>"><span>หานักบัญชี</span><strong>ทำเนียบ</strong><small>สำนักงานที่ยืนยันตัวตนแล้ว</small></a>
      <a class="kpi-card" href="<?= e(url('shop.php')) ?>"><span>ร้านไฟล์บัญชี</span><strong>ไฟล์พร้อมใช้</strong><small>Excel และ Template งานบัญชี</small></a>
    <?php else: ?>
      <a class="kpi-card is-dark" href="<?= e(url('account/purchases.php')) ?>"><span>ไฟล์ที่ซื้อ</span><strong><?= count($purchases) ?></strong><small>ดาวน์โหลดเวอร์ชันล่าสุดได้ตลอด</small></a>
      <a class="kpi-card" href="<?= e(url('tax-calculator.php')) ?>"><span>โปรแกรมคำนวณภาษี</span><strong>ฟรี</strong><small>ภาษีเงินได้บุคคลธรรมดา ปีล่าสุด</small></a>
      <a class="kpi-card" href="<?= e(url('accountants.php')) ?>"><span>หานักบัญชี</span><strong>ทำเนียบ</strong><small>สำนักงานที่ยืนยันตัวตนแล้ว</small></a>
    <?php endif; ?>
  </div>

  <div class="ov-panels acc-panels">
    <?php if ($isSeller && $profile): ?>
      <section class="ov-panel">
        <div class="ov-panel-h"><h3>คำขอติดต่อล่าสุด</h3><a class="pill-link" href="<?= e(url('account/leads.php')) ?>">ดูทั้งหมด</a></div>
        <?php if (!$leads): ?><p class="ov-empty">ยังไม่มีคำขอติดต่อ — โปรไฟล์ที่ครบถ้วนช่วยให้ลูกค้าติดต่อมามากขึ้น</p><?php endif; ?>
        <?php foreach ($leads as $l): ?>
          <a class="ov-row" href="<?= e(url('account/leads.php')) ?>">
            <span class="ov-av" aria-hidden="true"><?= e(mb_substr($l['name'], 0, 1)) ?></span>
            <span class="ov-main"><strong><?= e($l['name']) ?></strong><span><?= $l['source'] === 'tax_calculator' ? 'จากโปรแกรมคำนวณภาษี' : 'จากทำเนียบ' ?> · <?= e(thai_date($l['created_at'])) ?></span></span>
            <span class="badge<?= $l['status'] === 'new' ? ' live' : '' ?>"><?= e($leadStatus[$l['status']] ?? $l['status']) ?></span>
          </a>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <?php if ($isSeller): ?>
      <section class="ov-panel">
        <div class="ov-panel-h"><h3>สินค้าของฉัน</h3><a class="pill-link" href="<?= e(url('account/products.php')) ?>">จัดการ</a></div>
        <?php if (!$myProducts): ?><p class="ov-empty"><span>ยังไม่มีสินค้า</span><a class="btn btn-sm btn-outline" href="<?= e(url('account/product-edit.php')) ?>">ลงขายไฟล์แรก</a></p><?php endif; ?>
        <?php foreach (array_slice($myProducts, 0, 5) as $p): ?>
          <a class="ov-row" href="<?= e(url('account/product-edit.php?id=' . (int) $p['id'])) ?>">
            <span class="ov-main"><strong><?= e($p['title']) ?></strong><span>฿<?= $m((int) $p['price_satang']) ?> · รายได้สะสม ฿<?= $m((int) $p['net_satang']) ?></span></span>
            <span class="badge status-<?= e($p['status']) ?>"><?= e(Shop::STATUS_LABELS[$p['status']] ?? $p['status']) ?></span>
          </a>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <?php if (!$isNewCustomer): ?>
      <section class="ov-panel">
        <div class="ov-panel-h"><h3>ไฟล์ที่ซื้อล่าสุด</h3><a class="pill-link" href="<?= e(url('account/purchases.php')) ?>">ดูทั้งหมด</a></div>
        <?php if (!$purchases): ?><p class="ov-empty"><span>ยังไม่มีไฟล์ที่ซื้อ</span><a class="btn btn-sm btn-outline" href="<?= e(url('shop.php')) ?>">ดูร้านไฟล์บัญชี</a></p><?php endif; ?>
        <?php foreach (array_slice($purchases, 0, 4) as $pu): ?>
          <div class="ov-row">
            <span class="recent-ext"><?= e(strtoupper(pathinfo((string) $pu['file_name'], PATHINFO_EXTENSION) ?: 'FILE')) ?></span>
            <span class="ov-main"><a class="title-link" href="<?= e(url('product.php?slug=' . rawurlencode($pu['slug']))) ?>"><?= e($pu['title']) ?></a><span>ดาวน์โหลดแล้ว <?= (int) $pu['download_count'] ?>/<?= (int) $pu['max_downloads'] ?> ครั้ง</span></span>
            <a class="btn btn-ghost acc-dl" href="<?= e(url('download.php?product=' . (int) $pu['product_id'])) ?>">ดาวน์โหลด</a>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <section class="ov-panel acc-security">
      <div class="ov-panel-h"><h3>ความปลอดภัยของบัญชี</h3></div>
      <a class="ov-row" href="<?= e(url('account/email.php')) ?>">
        <span class="acc-sec-ico<?= $hasEmail && !$emailPending ? ' is-ok' : '' ?>"><?= $svg('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>', 18) ?></span>
        <span class="ov-main"><strong>อีเมล</strong><span><?= !$hasEmail ? 'ยังไม่มีอีเมล — เพิ่มไว้ใช้กู้รหัสผ่าน' : ($emailPending ? 'ยังไม่ได้ยืนยัน' : 'ยืนยันแล้ว') ?></span></span>
        <span class="badge status-<?= $hasEmail && !$emailPending ? 'approved' : 'pending' ?>"><?= $hasEmail && !$emailPending ? 'เรียบร้อย' : 'ควรทำ' ?></span>
      </a>
      <a class="ov-row" href="<?= e(url('account/security.php')) ?>">
        <span class="acc-sec-ico<?= $twoFa ? ' is-ok' : '' ?>"><?= $svg('<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>', 18) ?></span>
        <span class="ov-main"><strong>ยืนยันตัวตน 2 ขั้น</strong><span><?= $twoFa ? 'เปิดอยู่ — ใช้รหัสจากอีเมลเมื่อเข้าจากเครื่องใหม่' : 'ปิดอยู่ — เปิดเพื่อกันคนแอบเข้าบัญชี' ?></span></span>
        <span class="badge status-<?= $twoFa ? 'approved' : 'pending' ?>"><?= $twoFa ? 'เปิด' : 'แนะนำ' ?></span>
      </a>
      <a class="ov-row" href="<?= e(url('account/password.php')) ?>">
        <span class="acc-sec-ico is-ok"><?= $svg('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>', 18) ?></span>
        <span class="ov-main"><strong>รหัสผ่าน</strong><span>เปลี่ยนรหัสผ่านเป็นระยะ</span></span>
        <span class="ov-go"><?= $svg('<path d="M9 6l6 6-6 6"/>', 18) ?></span>
      </a>
    </section>

    <?php if (!$isSeller): ?>
      <section class="ov-panel acc-cta">
        <span class="acc-cta-ico"><?= $svg('<path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/>', 24) ?></span>
        <h3>เป็นนักบัญชีหรือไม่?</h3>
        <p>รับงานฟรีแลนซ์ หางานประจำ ลงโปรไฟล์ในทำเนียบ และลงขายไฟล์บัญชี — กรอกข้อมูลผู้ให้บริการแล้วเริ่มได้ทันที</p>
        <a class="btn btn-primary" href="<?= e(url('account/provider.php')) ?>">สมัครเป็นผู้ให้บริการ</a>
      </section>
    <?php endif; ?>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
