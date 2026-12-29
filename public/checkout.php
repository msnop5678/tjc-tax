<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$me = Auth::requireLogin();
$items = Shop::cartItems((int) $me['id']);
if (!$items) {
    flash('error', 'ตะกร้าว่าง หรือสินค้าในตะกร้าไม่สามารถซื้อได้แล้ว');
    redirect('cart.php');
}
$paidIds = array_column(array_filter($items, fn($i) => (int) $i['price_satang'] > 0), 'id');
if ($open = Shop::openOrderWith((int) $me['id'], $paidIds)) {
    // จ่ายคำสั่งซื้อเดิมแทนการสร้างใหม่ ลูกค้าจะได้ไม่จ่ายสองรอบ ไฟล์อื่นยังอยู่ในตะกร้า
    foreach (Shop::orderItems((int) $open['id']) as $it) {
        if (in_array($it['product_id'], $paidIds)) Shop::cartRemove((int) $it['product_id']);
    }
    flash('info', 'คุณมีคำสั่งซื้อไฟล์นี้ที่ยังไม่ได้ชำระอยู่แล้ว ชำระต่อที่หน้านี้ได้เลย' . (Shop::cartCount() ? ' ส่วนไฟล์อื่นยังอยู่ในตะกร้า' : ''));
    redirect('pay.php?order=' . rawurlencode($open['order_no']));
}
$total = array_sum(array_map(fn($i) => (int) $i['price_satang'], $items));
$maxTotal = (int) $GLOBALS['config']['shop']['max_order_total'];
if ($total > $maxTotal * 100) {
    flash('error', 'ชำระได้ไม่เกิน ' . number_format($maxTotal) . ' บาทต่อครั้ง กรุณาลบบางรายการแล้วแยกซื้อ');
    redirect('cart.php');
}
$inv = ['want' => false, 'name' => '', 'tax_id' => '', 'address' => ''];
$errors = [];

if (is_post()) {
    verify_csrf();
    $inv = [
        'want'    => !empty($_POST['want_invoice']),
        'name'    => str_limit(input('invoice_name'), 200),
        'tax_id'  => preg_replace('/\D/', '', input('invoice_tax_id')),
        'address' => str_limit(input('invoice_address'), 500),
    ];
    if ($inv['want']) {
        if ($inv['name'] === '') $errors['invoice_name'] = 'กรุณากรอกชื่อ/ชื่อกิจการ';
        if (!Shop::validTaxId($inv['tax_id'])) $errors['invoice_tax_id'] = 'เลขประจำตัวผู้เสียภาษีไม่ถูกต้อง';
        if ($inv['address'] === '') $errors['invoice_address'] = 'กรุณากรอกที่อยู่';
    } else {
        $inv = ['want' => false, 'name' => '', 'tax_id' => '', 'address' => ''];
    }
    if (empty($_POST['accept'])) $errors['accept'] = 'กรุณายอมรับเงื่อนไขการซื้อ';

    if (!$errors) {
        $order = Shop::createOrder((int) $me['id'], $items, $inv);
        Shop::cartClear();
        if ($order['status'] === 'paid') {
            flash('success', 'รับไฟล์เรียบร้อย ดาวน์โหลดได้เลย');
            redirect('account/purchases.php');
        }
        redirect('pay.php?order=' . rawurlencode($order['order_no']));
    }
}

$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';
$pageTitle = 'ชำระเงิน';
$activeNav = 'shop';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container"><h1>ยืนยันคำสั่งซื้อ</h1></div></section>
<div class="container narrow-lg">
  <div class="card">
    <?php foreach ($items as $it): ?>
      <div class="cart-row"><span><?= e($it['title']) ?></span><span></span><span class="price"><?= e(Shop::baht($it['price_satang'])) ?></span><span></span></div>
    <?php endforeach; ?>
    <div class="cart-total"><span>ยอดชำระ</span><strong><?= e($total ? Shop::baht($total) : 'ฟรี') ?></strong></div>
  </div>

  <form method="post" class="card form-stack" novalidate>
    <?= csrf_field() ?>
    <?php if ($total > 0): ?>
      <label class="check"><input type="checkbox" name="want_invoice" value="1" <?= $inv['want'] ? 'checked' : '' ?> data-toggle="inv">
        <span>ต้องการใบเสร็จ/ใบกำกับภาษีในนามกิจการ</span></label>
      <div id="inv" <?= $inv['want'] ? '' : 'hidden' ?>>
        <label class="field"><span>ชื่อบุคคล / ชื่อกิจการ</span><input type="text" name="invoice_name" value="<?= e($inv['name']) ?>" maxlength="200"><?= $err('invoice_name') ?></label>
        <label class="field"><span>เลขประจำตัวผู้เสียภาษี 13 หลัก</span><input type="text" name="invoice_tax_id" value="<?= e($inv['tax_id']) ?>" inputmode="numeric" maxlength="17"><?= $err('invoice_tax_id') ?></label>
        <label class="field"><span>ที่อยู่</span><textarea name="invoice_address" rows="2" maxlength="500"><?= e($inv['address']) ?></textarea><?= $err('invoice_address') ?></label>
      </div>
    <?php endif; ?>
    <?php if ($total > 0): /* Opn กำหนดให้แสดงนโยบายคืนเงินในหน้านี้ ข้อความต้องตรงกับ terms.php ข้อ 4 */ ?>
      <p class="small"><strong>นโยบายคืนเงิน</strong><br>เนื่องจากเป็นสินค้าดิจิทัลที่ดาวน์โหลดได้ทันที เราจะคืนเงินให้เฉพาะกรณีที่ไฟล์เสียหาย เปิดไม่ได้ หรือไม่ตรงกับรายละเอียดอย่างมีนัยสำคัญ โดยคุณต้องแจ้งภายใน 7 วันนับจากวันที่ซื้อ</p>
    <?php endif; ?>
    <label class="check"><input type="checkbox" name="accept" value="1">
      <span>ฉันเข้าใจว่าไฟล์ดิจิทัลดาวน์โหลดได้ทันทีหลังชำระเงิน และจะใช้งานตามสิทธิ์การใช้งานของแต่ละไฟล์ ไม่นำไปขายหรือแจกต่อ</span></label>
    <?= $err('accept') ?>
    <button class="btn btn-primary btn-block"><?= $total ? 'ไปหน้าชำระเงิน ' . e(Shop::baht($total)) : 'รับไฟล์ฟรี' ?></button>
  </form>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
