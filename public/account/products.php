<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$uid = (int) $me['id'];
if (!Auth::canSell($me)) require APP_ROOT . '/src/views/sell_gate.php';
$isAdmin = $me['role'] === 'admin';

if (is_post()) {
    verify_csrf();
    $act = input('action');
    if (in_array($act, ['hide', 'show'], true)) {
        Shop::setHidden($uid, (int) input('product_id'), $act === 'hide');
    }
    redirect('account/products.php');
}

$seller = Shop::sellerAccount($uid);
$products = Shop::sellerProducts($uid);
$totalNet = array_sum(array_column($products, 'net_satang'));

$pageTitle = $isAdmin ? 'สินค้าของเว็บ' : 'สินค้าของฉัน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1><?= e($pageTitle) ?></h1>
  <?php if ($isAdmin): ?>
    <p>สินค้าที่เว็บขายเอง — เผยแพร่ได้ทันทีโดยไม่ต้องรอตรวจ รายได้เข้าเว็บทั้งหมด</p>
  <?php else: ?>
    <p>รายได้สุทธิทั้งหมด <strong>฿<?= number_format((int) $totalNet / 100, 2) ?></strong> · <a class="pill-link" href="<?= e(url('account/sales.php')) ?>">ดูรายการขาย</a> · <a class="pill-link" href="<?= e(url('account/payouts.php')) ?>">การโอนรายได้</a></p>
  <?php endif; ?>
</div></section>
<div class="container">
  <?php if (!$seller && !$isAdmin): ?>
    <div class="alert alert-info">ก่อนส่งสินค้าให้ตรวจสอบ กรุณา <a href="<?= e(url('account/seller.php')) ?>">กรอกข้อมูลผู้ขายและบัญชีรับเงิน</a> (บันทึกเป็นร่างได้เลย)</div>
  <?php endif; ?>
  <p><a class="btn btn-primary" href="<?= e(url('account/product-edit.php')) ?>">+ ลงขายไฟล์ใหม่</a>
    <?php if ($seller && !$isAdmin): ?><a class="btn btn-ghost" href="<?= e(url('account/seller.php')) ?>">ข้อมูลผู้ขาย</a><?php endif; ?></p>

  <?php if (!$products): ?>
    <div class="card empty"><p>ยังไม่มีสินค้า</p><p class="muted small"><?= $isAdmin ? 'ลงขายไฟล์ของเว็บได้เลย สินค้าจะขึ้นในร้านทันที' : 'ไฟล์ Excel ที่คุณใช้ทำงานทุกวันอาจมีคนอยากซื้อ เริ่มจากไฟล์ที่ใช้บ่อยที่สุดก่อน' ?></p></div>
  <?php else: ?>
    <div class="card table-wrap adm-cards">
      <table class="data">
        <thead><tr><th>สินค้า</th><th>ราคา</th><th>สถานะ</th><th class="num">ขายแล้ว</th><th class="num">รายได้สุทธิ</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($products as $p): ?>
          <tr>
            <td><a class="title-link" href="<?= e(url('product.php?slug=' . rawurlencode($p['slug']))) ?>"><?= e($p['title']) ?></a><div class="muted small"><?= e($p['category_name'] ?? '') ?> · <?= e(strtoupper($p['file_types'] ?: 'ยังไม่มีไฟล์')) ?></div>
              <?php if (in_array($p['status'], ['rejected', 'suspended'], true) && $p['reject_reason']): ?><div class="error small">เหตุผล: <?= e($p['reject_reason']) ?></div><?php endif; ?></td>
            <td><?= e(Shop::baht($p['price_satang'])) ?></td>
            <td class="nowrap"><span class="badge status-<?= e($p['status']) ?>"><?= e(Shop::STATUS_LABELS[$p['status']]) ?></span></td>
            <td class="num"><?= number_format((int) $p['sales_count']) ?></td>
            <td class="num"><?= number_format((int) $p['net_satang'] / 100, 2) ?></td>
            <td class="actions">
              <?php if ($p['status'] !== 'suspended'): ?><a class="btn btn-sm btn-outline" href="<?= e(url('account/product-edit.php?id=' . (int) $p['id'])) ?>">แก้ไข</a><?php endif; ?>
              <?php if (in_array($p['status'], ['approved', 'hidden'], true)): ?>
                <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                  <button class="btn btn-sm btn-ghost" name="action" value="<?= $p['status'] === 'approved' ? 'hide' : 'show' ?>"><?= $p['status'] === 'approved' ? 'ซ่อน' : 'แสดง' ?></button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
