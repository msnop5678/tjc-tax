<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$me = Auth::requireLogin();
$order = Shop::orderByNo(input('order'));
if (!$order || (int) $order['buyer_id'] !== (int) $me['id']) not_found();
$provider = Payments::provider();
$selfUrl = url('pay.php?order=' . rawurlencode($order['order_no']));
$omise = $provider === 'omise' ? Payments::client() : null;
$items = Shop::orderItems((int) $order['id']);
// ไฟล์หายหลังสั่งซื้อ: ไม่รับเงินค่าไฟล์ที่ดาวน์โหลดไม่ได้
$fileMissing = (bool) array_filter($items, fn($it) => Shop::fileMissing((int) $it['product_id']));
// มีไฟล์จากคำสั่งซื้ออื่นแล้ว: ไม่รับเงินซ้ำ
$owned = array_filter($items, fn($it) => (int) $it['price_satang'] > 0 && Shop::owns((int) $me['id'], (int) $it['product_id']));

if (is_post()) {
    verify_csrf();
    $action = input('action');
    if ($order['status'] !== 'pending' || Payments::cardOnHold($selfUrl)) redirect($selfUrl);

    if ($action === 'cancel') {
        // จ่ายไปแล้วแต่ผลยังมาไม่ถึง → ไม่ยกเลิก ให้หน้าชำระเงินแจ้งผลแทน
        if ($omise && $omise->isConfigured() && Payments::syncOrder($order)['status'] !== 'pending') redirect($selfUrl);
        Shop::cancelOrder((int) $order['id'], (int) $me['id']);
        flash('info', 'ยกเลิกคำสั่งซื้อแล้ว');
        redirect('account/purchases.php');
    }

    if ($fileMissing || $owned) redirect($selfUrl);   // หน้าชำระเงินแสดงเหตุผล

    // ---- โหมดจำลอง (mock) ----
    if ($action === 'mock_pay' && $provider === 'mock') {
        Shop::markPaid((int) $order['id'], 'mock', 'MOCK-' . bin2hex(random_bytes(6)), input('method') ?: 'promptpay', null);
        Shop::flashPaid((int) $order['id']);
        redirect('account/purchases.php');
    }

    // ---- Opn Payments ----
    if ($omise) {
        try {
            if ($action === 'promptpay') {
                Payments::createPromptPay($order);
                redirect($selfUrl . '#promptpay');
            }
            if ($action === 'card') {
                $a = Payments::createCard($order, input('omiseToken'));
                if ($a['status'] === 'pending' && $a['authorize_uri']) {
                    redirect($a['authorize_uri']);                   // ไปหน้า OTP / 3-D Secure ของธนาคาร
                }
                if ($a['status'] === 'successful') {
                    Shop::flashPaid((int) $order['id']);
                    redirect('account/purchases.php');
                }
                flash('error', Payments::friendlyError($a['failure_message']));
                redirect($selfUrl);
            }
            // โหมดทดสอบ: จำลองว่าลูกค้าสแกน QR จ่ายแล้ว
            if ($action === 'test_mark_paid' && $omise->isTestMode()) {
                $a = Payments::activePromptPay((int) $order['id']);
                if ($a) {
                    $omise->markAsPaid($a['charge_id']);
                    Payments::syncCharge($a['charge_id']);
                }
                redirect($selfUrl);
            }
        } catch (OmiseApiError $ex) {
            error_log('[pay] ' . $ex->omiseCode . ': ' . $ex->getMessage());
            if ($action !== 'card' || !Payments::holdCard($ex, $selfUrl)) flash('error', Payments::friendlyError($ex->getMessage()));
            redirect($selfUrl);
        } catch (Throwable $ex) {
            error_log('[pay] ' . $ex->getMessage());
            if ($action !== 'card' || !Payments::holdCard($ex, $selfUrl)) flash('error', 'ระบบชำระเงินขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้ง');
            redirect($selfUrl);
        }
    }
    redirect($selfUrl);
}

// เช็กสถานะล่าสุดกับ Opn ทุกครั้งที่เปิดหน้า (เผื่อ webhook ยังมาไม่ถึง)
if ($omise && $order['status'] === 'pending' && $omise->isConfigured()) {
    $order = Payments::syncOrder($order);
}
if ($order['status'] === 'paid') {
    Shop::flashPaid((int) $order['id']);
    redirect('account/purchases.php');
}

$onHold = Payments::cardOnHold($selfUrl);
$qr = $omise ? Payments::activePromptPay((int) $order['id']) : null;
$pageTitle = 'ชำระเงิน ' . $order['order_no'];
$activeNav = 'shop';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container"><h1>ชำระเงิน</h1><p>คำสั่งซื้อ <?= e($order['order_no']) ?></p></div></section>
<div class="container narrow-lg">
  <div class="card">
    <?php foreach ($items as $it): ?>
      <div class="cart-row"><span><?= e($it['title']) ?></span><span></span><span class="price"><?= e(Shop::baht($it['price_satang'])) ?></span><span></span></div>
    <?php endforeach; ?>
    <div class="cart-total"><span>ยอดชำระ</span><strong><?= e(Shop::baht($order['total_satang'])) ?></strong></div>
  </div>

  <?php if ($order['status'] === 'paid'): ?>
    <div class="alert alert-success alert-act"><span>ชำระเงินแล้ว</span><a class="btn btn-sm btn-outline" href="<?= e(url('account/purchases.php')) ?>">ไปที่ไฟล์ของฉัน</a></div>

  <?php elseif ($order['status'] !== 'pending'): ?>
    <div class="alert alert-error">คำสั่งซื้อนี้ถูกยกเลิกแล้ว</div>

  <?php elseif ($onHold): ?>
    <div class="alert alert-warn alert-act"><span><strong>ยังไม่ทราบผลการตัดบัตร</strong> เงินอาจถูกตัดไปแล้ว กรุณาอย่าจ่ายซ้ำ ระบบกำลังตรวจสอบกับผู้ให้บริการ กลับมาดูผลที่หน้านี้ในอีกประมาณ 10 นาที</span><a class="btn btn-sm btn-outline" href="<?= e($selfUrl) ?>">ตรวจสอบผลอีกครั้ง</a></div>

  <?php elseif ($owned): ?>
    <div class="alert alert-warn alert-act"><span>คุณซื้อ “<?= e(implode(', ', array_column($owned, 'title'))) ?>” แล้ว จึงไม่ต้องจ่ายอีก กรุณายกเลิกคำสั่งซื้อนี้<?= count($owned) < count($items) ? ' แล้วสั่งเฉพาะไฟล์ที่เหลือใหม่' : '' ?></span><a class="btn btn-sm btn-outline" href="<?= e(url('account/purchases.php')) ?>">ไปที่ไฟล์ของฉัน</a></div>

  <?php elseif ($fileMissing): ?>
    <div class="alert alert-error">ไฟล์ในคำสั่งซื้อนี้ไม่พร้อมให้ดาวน์โหลดชั่วคราว จึงยังชำระเงินไม่ได้ กรุณาลองใหม่ภายหลังหรือยกเลิกคำสั่งซื้อ</div>

  <?php elseif ($provider === 'mock'): ?>
    <div class="card pay-box">
      <div class="alert alert-warn small"><strong>โหมดจำลอง:</strong> ยังไม่ได้เชื่อมผู้ให้บริการรับชำระเงินจริง ปุ่มด้านล่างใช้จำลองว่าลูกค้าจ่ายเงินสำเร็จ</div>
      <div class="qr-placeholder" aria-hidden="true">QR<br>PromptPay</div>
      <form method="post" class="pay-actions">
        <?= csrf_field() ?><input type="hidden" name="action" value="mock_pay">
        <button class="btn btn-primary" name="method" value="promptpay">จำลอง: จ่ายด้วย PromptPay สำเร็จ</button>
        <button class="btn btn-ghost" name="method" value="card">จำลอง: จ่ายด้วยบัตรสำเร็จ</button>
      </form>
    </div>

  <?php elseif ($omise && !$omise->isConfigured()): ?>
    <div class="alert alert-error">ระบบชำระเงินยังไม่พร้อมใช้งาน กรุณาลองใหม่ภายหลัง</div>

  <?php elseif ($omise): ?>
    <?php if ($omise->isTestMode()): ?>
      <div class="alert alert-warn small"><strong>โหมดทดสอบของ Opn:</strong> ไม่มีการตัดเงินจริง · บัตรทดสอบ 4242 4242 4242 4242 วันหมดอายุใดก็ได้ในอนาคต CVV ใดก็ได้</div>
    <?php endif; ?>

    <div class="pay-methods">
      <div class="card pay-box" id="promptpay">
        <h2 class="h3">PromptPay QR</h2>
        <?php if ($qr): ?>
          <p class="muted small">สแกนด้วยแอปธนาคารใดก็ได้</p>
          <?php if ($qr['qr_uri']): ?><img class="qr-img" src="<?= e($qr['qr_uri']) ?>" alt="QR Code PromptPay ยอด <?= e(Shop::baht($order['total_satang'])) ?>"><?php endif; ?>
          <p><strong><?= e(Shop::baht($order['total_satang'])) ?></strong></p>
          <p class="small" id="pay-wait" aria-live="polite">⏳ รอการชำระเงิน… หน้านี้จะเปลี่ยนอัตโนมัติเมื่อจ่ายแล้ว</p>
          <?php if ($qr['expires_at']): ?><p class="muted small">QR หมดอายุ <span id="qr-exp" data-exp="<?= e((string) strtotime($qr['expires_at'])) ?>"><?= e(date('H:i', strtotime($qr['expires_at']))) ?> น.</span></p><?php endif; ?>
          <?php if ($omise->isTestMode()): ?>
            <form method="post"><?= csrf_field() ?><button class="btn btn-ghost" name="action" value="test_mark_paid">ทดสอบ: จำลองลูกค้าสแกนจ่ายแล้ว</button></form>
          <?php endif; ?>
        <?php else: ?>
          <p class="muted small">สแกนจ่ายผ่านแอปธนาคาร ไม่มีค่าธรรมเนียมสำหรับผู้ซื้อ</p>
          <form method="post"><?= csrf_field() ?><button class="btn btn-primary btn-block" name="action" value="promptpay">สร้าง QR สำหรับชำระเงิน</button></form>
        <?php endif; ?>
      </div>

      <div class="card pay-box">
        <h2 class="h3">บัตรเครดิต / เดบิต</h2>
        <p class="muted small">Visa · Mastercard · JCB<br>ข้อมูลบัตรส่งตรงถึง Opn Payments ไม่ผ่านเซิร์ฟเวอร์ของเรา</p>
        <form method="post" id="card-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="card">
          <input type="hidden" name="omiseToken">
          <button type="button" class="btn btn-primary btn-block" id="card-btn" disabled>ชำระด้วยบัตร</button>
        </form>
      </div>
    </div>

    <script src="<?= e($GLOBALS['config']['payment']['omise']['js_url']) ?>"></script>
    <script<?= nonce_attr() ?>>
    (function () {
      var btn = document.getElementById('card-btn'), form = document.getElementById('card-form');
      if (window.OmiseCard) {
        OmiseCard.configure({ publicKey: <?= json_for_script($omise->publicKey()) ?> });
        btn.disabled = false;
        btn.addEventListener('click', function () {
          OmiseCard.open({
            amount: <?= (int) $order['total_satang'] ?>,
            currency: 'THB',
            defaultPaymentMethod: 'credit_card',
            frameLabel: <?= json_for_script($GLOBALS['config']['app_name']) ?>,
            submitLabel: 'ชำระเงิน',
            onCreateTokenSuccess: function (token) {
              if (!/^tokn_/.test(token)) return;
              form.omiseToken.value = token;
              btn.disabled = true; btn.textContent = 'กำลังดำเนินการ…';
              form.submit();
            }
          });
        });
      } else {
        btn.textContent = 'โหลดระบบชำระด้วยบัตรไม่สำเร็จ กรุณารีเฟรช';
      }

      // รอ QR: เช็กสถานะทุก 4 วินาที
      if (document.getElementById('pay-wait')) {
        var statusUrl = <?= json_for_script(url('pay-status.php?order=' . rawurlencode($order['order_no']))) ?>;
        var tries = 0;
        var tick = function () {
          if (++tries > 225) return;   // หยุดหลัง ~15 นาที
          fetch(statusUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
              if (d.status === 'paid') { location.href = d.redirect; return; }
              if (d.status === 'expired') { location.reload(); return; }
              setTimeout(tick, 4000);
            })
            .catch(function () { setTimeout(tick, 8000); });
        };
        setTimeout(tick, 4000);
        var exp = document.getElementById('qr-exp');
        if (exp) setInterval(function () {
          var left = parseInt(exp.dataset.exp, 10) - Math.floor(Date.now() / 1000);
          if (left <= 0) { exp.textContent = 'แล้ว'; return; }
          var m = Math.floor(left / 60), s = left % 60;
          exp.textContent = 'ในอีก ' + (m >= 60 ? Math.floor(m / 60) + ' ชม. ' + (m % 60) + ' นาที' : m + ':' + (s < 10 ? '0' : '') + s + ' นาที');
        }, 1000);
      }
    })();
    </script>
  <?php else: ?>
    <div class="alert alert-error">ยังไม่ได้ตั้งค่าผู้ให้บริการรับชำระเงิน "<?= e($provider) ?>"</div>
  <?php endif; ?>

  <?php if ($order['status'] === 'pending' && !$onHold): ?>
    <form method="post" class="center"><?= csrf_field() ?><input type="hidden" name="action" value="cancel">
      <button class="btn btn-sm btn-ghost set-danger-link" data-confirm="ยกเลิกคำสั่งซื้อนี้?">ยกเลิกคำสั่งซื้อ</button></form>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
