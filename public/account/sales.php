<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$sales = Shop::sellerSales((int) $me['id']);
$sum = ['price' => 0, 'fee' => 0, 'net' => 0];
foreach ($sales as $s) {
    $sum['price'] += (int) $s['price_satang'];
    $sum['fee'] += (int) $s['commission_satang'];
    $sum['net'] += (int) $s['seller_net_satang'];
}
$m = fn(int $satang) => number_format($satang / 100, 2);

$pageTitle = 'รายการขาย';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container"><h1>รายการขาย</h1>
  <p><a class="pill-link is-back" href="<?= e(url('account/products.php')) ?>">สินค้าของฉัน</a></p></div></section>
<div class="container">
  <div class="stat-row">
    <div class="card stat"><div class="muted small">ยอดขายรวม</div><div class="big-num"><?= $m($sum['price']) ?></div></div>
    <div class="card stat"><div class="muted small">ค่าธรรมเนียมแพลตฟอร์ม</div><div class="big-num"><?= $m($sum['fee']) ?></div></div>
    <div class="card stat"><div class="muted small">รายได้สุทธิของคุณ</div><div class="big-num"><?= $m($sum['net']) ?></div></div>
  </div>
  <p class="muted small">รายได้จะโอนเข้าบัญชีตามรอบ หลังพ้นระยะคุ้มครองผู้ซื้อ <?= Payouts::holdDays() ?> วัน</p>
  <p><a class="pill-link" href="<?= e(url('account/payouts.php')) ?>">ดูยอดรอโอนและประวัติการโอน</a></p>
  <?php if (!$sales): ?>
    <div class="card empty"><p class="muted">ยังไม่มีรายการขาย</p></div>
  <?php else: ?>
    <div class="card table-wrap adm-cards">
      <table class="data pay-table">
        <thead><tr><th>สินค้า</th><th class="num">ราคา</th><th class="num">ค่าธรรมเนียม</th><th class="num">สุทธิ</th></tr></thead>
        <tbody>
          <?php foreach ($sales as $s): ?>
            <tr><td><?= e($s['title']) ?><div class="muted small"><span class="nowrap"><?= e(thai_date($s['paid_at'])) ?></span> · <span class="nowrap"><?= e($s['order_no']) ?></span></div></td>
              <td class="num"><?= $m((int) $s['price_satang']) ?></td><td class="num"><?= $m((int) $s['commission_satang']) ?></td><td class="num"><?= $m((int) $s['seller_net_satang']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
