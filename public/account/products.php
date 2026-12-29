<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$uid = (int) $me['id'];
if (!Auth::canSell($me)) require APP_ROOT . '/src/views/sell_gate.php';
$isAdmin = $me['role'] === 'admin';

$q = str_limit(input('q'), 100);
$status = isset(Shop::STATUS_LABELS[input('status')]) ? input('status') : '';
$link = fn(array $over) => 'account/products.php' . (($qs = http_build_query(array_filter($over + ['q' => $q, 'status' => $status]))) ? '?' . $qs : '');

if (is_post()) {
    verify_csrf();
    $act = input('action');
    if (in_array($act, ['hide', 'show'], true)) {
        if (Shop::setHidden($uid, (int) input('product_id'), $act === 'hide')) flash('success', $act === 'hide' ? 'ซ่อนสินค้าแล้ว ลูกค้าจะไม่เห็นในร้าน' : 'แสดงสินค้าในร้านแล้ว');
        else flash('error', 'เปลี่ยนสถานะไม่ได้ สถานะสินค้าอาจเปลี่ยนไปแล้ว');
    }
    redirect($link(['page' => max(1, (int) input('page'))]));   // อยู่แท็บและหน้าเดิม
}

$seller = Shop::sellerAccount($uid);
['rows' => $products, 'counts' => $counts, 'all' => $all, 'total' => $total, 'page' => $page, 'pages' => $pages] = Shop::sellerProductPage($uid, $q, $status, (int) input('page'));

$pageTitle = $isAdmin ? 'สินค้าของเว็บ' : 'สินค้าของฉัน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero has-action"><div class="container"><div>
  <h1><?= e($pageTitle) ?></h1>
  <?php if ($isAdmin): ?>
    <p>สินค้าที่เว็บขายเอง — เผยแพร่ได้ทันทีโดยไม่ต้องรอตรวจ รายได้เข้าเว็บทั้งหมด</p>
  <?php else: ?>
    <p>รายได้สุทธิทั้งหมด <strong>฿<?= number_format(Shop::sellerNet($uid) / 100, 2) ?></strong></p>
    <p><a class="pill-link" href="<?= e(url('account/sales.php')) ?>">ดูรายการขาย</a> <a class="pill-link" href="<?= e(url('account/payouts.php')) ?>">การโอนรายได้</a></p>
  <?php endif; ?></div>
  <a class="btn btn-primary" href="<?= e(url('account/product-edit.php')) ?>">+ ลงขายไฟล์ใหม่</a>
</div></section>
<div class="container">
  <?php if (!$seller && !$isAdmin): ?>
    <div class="alert alert-warn alert-act"><span>ก่อนส่งสินค้าให้ตรวจสอบ กรุณากรอกข้อมูลผู้ขายและบัญชีรับเงิน (บันทึกเป็นร่างได้เลย)</span><a class="btn btn-sm btn-outline" href="<?= e(url('account/seller.php')) ?>">กรอกข้อมูลผู้ขาย</a></div>
  <?php endif; ?>

  <?php if (!$all): ?>
    <div class="card empty"><p>ยังไม่มีสินค้า</p><p class="muted small"><?= $isAdmin ? 'ลงขายไฟล์ของเว็บได้เลย สินค้าจะขึ้นในร้านทันที' : 'ไฟล์ Excel ที่คุณใช้ทำงานทุกวันอาจมีคนอยากซื้อ เริ่มจากไฟล์ที่ใช้บ่อยที่สุดก่อน' ?></p></div>
  <?php else: ?>
    <nav class="tabs live-tabs" aria-label="กรองตามสถานะ">
      <a href="<?= e(url($link(['status' => '']))) ?>" <?= $status === '' ? 'class="active" aria-current="page"' : '' ?>>ทั้งหมด (<?= array_sum($counts) ?>)</a>
      <?php foreach (Shop::STATUS_LABELS as $k => $label): if (!isset($all[$k]) && $status !== $k) continue; ?>
        <a href="<?= e(url($link(['status' => $k]))) ?>" <?= $status === $k ? 'class="active" aria-current="page"' : '' ?>><?= e($label) ?> (<?= $counts[$k] ?? 0 ?>)</a>
      <?php endforeach; ?>
    </nav>
    <form method="get" class="card pf-filters" id="live-search" action="<?= e(url('account/products.php')) ?>"<?= array_sum($all) <= 20 && $q === '' ? ' hidden' : '' ?>>
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <div class="pf-q"><input type="search" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="ค้นหาชื่อสินค้า" aria-label="ค้นหาชื่อสินค้า"><button class="btn btn-primary btn-sm">ค้นหา</button></div>
    </form>
    <div class="live-info"><p class="muted small live-found" role="status">พบ <?= number_format($total) ?> รายการ<?= $pages > 1 ? ' · หน้า ' . $page . '/' . $pages : '' ?></p></div>
    <div id="live-results" tabindex="-1">
    <?php if (!$products): ?><div class="card empty"><p>ไม่พบสินค้า<?= $q !== '' ? 'ที่ชื่อมีคำว่า “' . e($q) . '”' : 'ในสถานะนี้' ?></p></div><?php else: ?>
    <div class="card table-wrap adm-cards">
      <table class="data">
        <thead><tr><th>สินค้า</th><th>ราคา</th><th>สถานะ</th><th class="num nowrap">ขายแล้ว</th><th class="num nowrap">รายได้สุทธิ</th><th></th></tr></thead>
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
                <form method="post" class="inline" data-ajax><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                  <button class="btn btn-sm btn-ghost" name="action" value="<?= $p['status'] === 'approved' ? 'hide' : 'show' ?>"><?= $p['status'] === 'approved' ? 'ซ่อน' : 'แสดง' ?></button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
      <nav class="pager" aria-label="หน้า"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e(url($link(['page' => $i]))) ?>" <?= $i === $page ? 'class="active" aria-current="page"' : '' ?>><?= $i ?></a><?php endfor; ?></nav>
    <?php endif; ?>
    <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
