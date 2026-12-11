<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
if ($me['role'] === 'admin') redirect('admin/');   // แอดมิน: ภาพรวมคือหน้าหลังบ้าน (เห็นข้อมูลทั้งระบบ)
$uid = (int) $me['id'];
$profile = Accountants::findByUser($uid);
$counts = $profile ? Accountants::leadCounts((int) $profile['id']) : null;
$purchases = Shop::purchases($uid);
$myProducts = Shop::sellerProducts($uid);
$side = Auth::side($me);
$isSeller = $side === 'accountant';   // นักบัญชีขายไฟล์และรับโอนรายได้ (แอดมิน = เว็บขายเอง ไม่มีรอบโอน)
$bal = $isSeller ? Payouts::balances($uid) : null;
$liveProducts = count(array_filter($myProducts, fn($p) => $p['status'] === 'approved'));
$pendingProducts = count(array_filter($myProducts, fn($p) => $p['status'] === 'pending'));
$m = fn(int $s) => number_format($s / 100, 2);

$pageTitle = 'บัญชีของฉัน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="profile-hero account-hero">
  <div class="container profile-head">
    <div class="acc-avatar xl" aria-hidden="true"><?= e(mb_substr($me['display_name'], 0, 1)) ?></div>
    <div class="profile-info">
      <h1>สวัสดี <?= e($me['display_name']) ?></h1>
      <div class="profile-loc"><?= e(Auth::hasEmail($me['email']) ? $me['email'] : 'ชื่อผู้ใช้: ' . Auth::loginName($me['email'])) ?></div>
      <div class="acc-badges"><span class="role-chip role-<?= e($side) ?>" title="<?= e(Auth::SIDES[$side]['desc']) ?>">บัญชี<?= e(Auth::SIDES[$side]['label']) ?></span><?php if ($profile): ?><span class="badge live">มีสำนักงานในทำเนียบ</span><?php endif; ?></div>
    </div>
    <div class="profile-actions">
      <a class="btn btn-outline" href="<?= e(url('tax-calculator.php')) ?>">คำนวณภาษี</a>
      <a class="btn btn-ghost" href="<?= e(url('account/password.php')) ?>">เปลี่ยนรหัสผ่าน</a>    </div>
  </div>
</section>

<div class="container">
  <div class="dash-stats">
    <a class="dash-stat" href="<?= e(url('account/purchases.php')) ?>"><span class="ds-label">ไฟล์ที่ซื้อ</span><span class="ds-num"><?= count($purchases) ?></span><span class="ds-sub">ดาวน์โหลดได้ทุกเมื่อ</span></a>
    <?php if ($counts): ?>
      <a class="dash-stat <?= $counts['new'] ? 'is-hot' : '' ?>" href="<?= e(url('account/leads.php')) ?>"><span class="ds-label">คำขอติดต่อใหม่</span><span class="ds-num"><?= (int) $counts['new'] ?></span><span class="ds-sub">ติดต่อแล้ว <?= (int) $counts['contacted'] ?> · ปิดงาน <?= (int) $counts['closed'] ?></span></a>
    <?php endif; ?>
    <?php if ($isSeller): ?>
      <a class="dash-stat" href="<?= e(url('account/products.php')) ?>"><span class="ds-label">สินค้าวางขาย</span><span class="ds-num"><?= $liveProducts ?></span><span class="ds-sub"><?= $pendingProducts ? 'รอตรวจ ' . $pendingProducts . ' รายการ' : 'ทั้งหมด ' . count($myProducts) . ' รายการ' ?></span></a>
      <a class="dash-stat" href="<?= e(url('account/payouts.php')) ?>"><span class="ds-label">รายได้รอโอน (บาท)</span><span class="ds-num"><?= $m($bal['hold'] + $bal['available'] + $bal['processing']) ?></span><span class="ds-sub">โอนแล้ว ฿<?= $m($bal['paid']) ?></span></a>
    <?php endif; ?>
  </div>

  <div class="dash-grid">
    <div class="dash-card">
      <span class="dash-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 13h6M9 17h6"/></svg></span>
      <h2>ไฟล์ของฉัน</h2>
      <p>ไฟล์ที่ซื้อแล้ว ดาวน์โหลดเวอร์ชันล่าสุดได้ตลอด</p>
      <a class="btn btn-primary" href="<?= e(url('account/purchases.php')) ?>">ไฟล์ที่ซื้อ</a>
    </div>

    <?php if ($profile): ?>
      <div class="dash-card">
        <span class="dash-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/></svg></span>
        <h2>สำนักงานของฉัน</h2>
        <p><strong><?= e($profile['office_name']) ?></strong><br><span class="muted small"><?= e($profile['province']) ?> · แพ็กเกจ <?= e(strtoupper($profile['plan'])) ?></span></p>
        <div class="dash-actions">
          <a class="btn btn-primary" href="<?= e(url('account/profile.php')) ?>">แก้ไขข้อมูล</a>
          <a class="btn btn-ghost" href="<?= e(url('accountant.php?slug=' . rawurlencode($profile['slug']))) ?>">ดูหน้าโปรไฟล์</a>
        </div>
      </div>
      <div class="dash-card">
        <span class="dash-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 5h16v11H8l-4 4z"/></svg></span>
        <h2>คำขอติดต่อจากลูกค้า</h2>
        <p><?= (int) $counts['new'] ? 'มีคำขอใหม่ <strong>' . (int) $counts['new'] . '</strong> รายการ รีบติดต่อกลับเพื่อโอกาสปิดงานที่สูงขึ้น' : 'ยังไม่มีคำขอใหม่' ?></p>
        <a class="btn btn-primary" href="<?= e(url('account/leads.php')) ?>">ดูคำขอทั้งหมด</a>
      </div>
    <?php elseif ($side !== 'admin'): $hasProvider = Providers::exists($uid); ?>
      <div class="dash-card dash-card-cta">
        <span class="dash-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/></svg></span>
        <?php if ($hasProvider): ?>
          <h2>ลงโปรไฟล์ในทำเนียบ</h2>
          <p>ยืนยันตัวตนแล้ว ขั้นต่อไป: ลงโปรไฟล์ฟรี ให้ผู้ว่าจ้างค้นหาเจอและส่งคำขอติดต่อถึงคุณโดยตรง</p>
          <a class="btn btn-primary" href="<?= e(url('account/profile.php')) ?>">ลงโปรไฟล์ในทำเนียบ</a>
        <?php else: ?>
          <h2>เป็นนักบัญชีหรือไม่?</h2>
          <p>รับงานฟรีแลนซ์ หางานประจำ หรือลงขายไฟล์บัญชี — กรอกข้อมูลผู้ให้บริการ (รูปแบบงาน และตำแหน่งที่ทำได้) แล้วเริ่มได้ทันที</p>
          <a class="btn btn-primary" href="<?= e(url('account/provider.php')) ?>">สมัครเป็นผู้ให้บริการ</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($side !== 'customer'): ?>
    <div class="dash-card">
      <span class="dash-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/></svg></span>
      <h2><?= $side === 'admin' ? 'สินค้าของเว็บ' : 'ขายไฟล์บัญชี' ?></h2>
      <p><?= $side === 'admin' ? 'ไฟล์ที่เว็บขายเอง เผยแพร่ได้ทันที รายได้เข้าเว็บทั้งหมด' : 'ลงขายไฟล์ Excel / Template งานบัญชีของคุณ' ?></p>
      <div class="dash-actions">
        <a class="btn btn-primary" href="<?= e(url('account/products.php')) ?>"><?= $side === 'admin' ? 'จัดการสินค้า' : 'สินค้าของฉัน' ?></a>
        <?php if ($isSeller): ?><a class="btn btn-ghost" href="<?= e(url('account/sales.php')) ?>">รายการขาย</a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($isSeller): ?>
      <div class="dash-card">
        <span class="dash-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="2" y="6" width="20" height="13" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span>
        <h2>การโอนรายได้</h2>
        <p>ยอดพร้อมโอนรอบถัดไป <strong>฿<?= $m($bal['available']) ?></strong><br><span class="muted small">อยู่ในระยะคุ้มครอง ฿<?= $m($bal['hold']) ?></span></p>
        <div class="dash-actions">
          <a class="btn btn-primary" href="<?= e(url('account/payouts.php')) ?>">ประวัติการโอน</a>
          <a class="btn btn-ghost" href="<?= e(url('account/seller.php')) ?>">บัญชีรับเงิน</a>
        </div>
      </div>
    <?php endif; ?>

    <div class="dash-card">
      <span class="dash-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 6h8v3H8zM8 13h.01M12 13h.01M16 13h.01M8 17h.01M12 17h.01M16 17h.01"/></svg></span>
      <h2>คำนวณภาษี</h2>
      <p>คำนวณและวางแผนภาษีเงินได้บุคคลธรรมดาฟรี</p>
      <a class="btn btn-ghost" href="<?= e(url('tax-calculator.php')) ?>">ไปที่โปรแกรมคำนวณภาษี</a>
    </div>
  </div>

  <?php if ($purchases): ?>
    <div class="dash-recent">
      <h2 class="card-title">ไฟล์ที่ซื้อล่าสุด</h2>
      <?php foreach (array_slice($purchases, 0, 3) as $pu): ?>
        <div class="recent-row">
          <span class="recent-ext"><?= e(strtoupper(pathinfo((string) $pu['file_name'], PATHINFO_EXTENSION) ?: 'FILE')) ?></span>
          <div><a href="<?= e(url('product.php?slug=' . rawurlencode($pu['slug']))) ?>"><strong><?= e($pu['title']) ?></strong></a>
            <div class="muted small">ซื้อเมื่อ <?= e(thai_date($pu['paid_at'])) ?> · ดาวน์โหลดแล้ว <?= (int) $pu['download_count'] ?>/<?= (int) $pu['max_downloads'] ?> ครั้ง</div></div>
          <a class="btn btn-outline" href="<?= e(url('download.php?product=' . (int) $pu['product_id'])) ?>">ดาวน์โหลด</a>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
