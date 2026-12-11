<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$items = Shop::purchases((int) $me['id']);
$pending = Shop::pendingOrders((int) $me['id']);

$pageTitle = 'ไฟล์ของฉัน';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container"><h1>ไฟล์ของฉัน</h1><p>ไฟล์ที่ซื้อแล้ว ดาวน์โหลดเวอร์ชันล่าสุดได้ที่นี่</p></div></section>
<div class="container">
  <?php foreach ($pending as $o): ?>
    <div class="alert alert-info">คำสั่งซื้อ <?= e($o['order_no']) ?> (<?= e(Shop::baht($o['total_satang'])) ?>) ยังไม่ได้ชำระเงิน · <a href="<?= e(url('pay.php?order=' . rawurlencode($o['order_no']))) ?>">ชำระเงิน</a></div>
  <?php endforeach; ?>

  <?php if (!$items): ?>
    <div class="card empty"><p>ยังไม่มีไฟล์</p><a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">ไปที่ร้านไฟล์บัญชี</a></div>
  <?php else: ?>
    <div class="card table-wrap adm-cards">
      <table class="data">
        <thead><tr><th>ไฟล์</th><th>คำสั่งซื้อ</th><th>สิทธิ์การใช้งาน</th><th class="num">ดาวน์โหลดแล้ว</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): $left = (int) $it['max_downloads'] - (int) $it['download_count']; ?>
          <tr>
            <td><a href="<?= e(url('product.php?slug=' . rawurlencode($it['slug']))) ?>"><?= e($it['title']) ?></a>
              <div class="muted small"><?= e((string) $it['file_name']) ?> · เวอร์ชัน <?= (int) $it['version'] ?> · โดย <?= e($it['seller_name']) ?></div></td>
            <td class="small"><?= e($it['order_no']) ?><br><span class="muted"><?= e(thai_date($it['paid_at'])) ?></span>
              <br><a href="<?= e(url('account/receipt.php?order=' . rawurlencode($it['order_no']))) ?>" target="_blank" rel="noopener"><?= !empty($GLOBALS['config']['company']['vat_registered']) ? 'ใบกำกับภาษี' : 'ใบเสร็จ' ?></a></td>
            <td class="small"><?= e(Shop::LICENSE_LABELS[$it['license_type']]) ?></td>
            <td class="num"><?= (int) $it['download_count'] ?>/<?= (int) $it['max_downloads'] ?></td>
            <td><?php if ($left > 0): ?><a class="btn btn-primary" href="<?= e(url('download.php?product=' . (int) $it['product_id'])) ?>">ดาวน์โหลด</a>
              <?php else: ?><span class="muted small">ครบจำนวนครั้ง</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
