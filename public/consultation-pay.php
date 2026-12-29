<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$me = Auth::requireLogin();
$bookingId = (int) input('booking');
$booking = Consultations::bookingForCustomer($bookingId, (int) $me['id']);
if (!$booking) not_found();
$provider = Payments::provider();
$selfUrl = url('consultation-pay.php?booking=' . $bookingId);
$omise = $provider === 'omise' ? Payments::client() : null;
$error = null;

if (is_post()) {
    verify_csrf();
    if ($booking['status'] !== 'payment_pending') redirect(url('account/consultations.php'));
    if (Payments::cardOnHold($selfUrl)) redirect($selfUrl);
    $action = input('action');
    if ($action === 'mock_pay' && $provider === 'mock') {
        try {
            ConsultationPayments::mockPay($bookingId, (int) $me['id'], input('method'));
            flash('success', 'ชำระเงินสำเร็จ ผู้เชี่ยวชาญได้รับการยืนยันนัดแล้ว');
            redirect(url('account/consultations.php'));
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif ($omise) {
        try {
            if ($action === 'promptpay') {
                ConsultationPayments::createPromptPay($booking);
                redirect($selfUrl . '#promptpay');
            }
            if ($action === 'card') {
                $attempt = ConsultationPayments::createCard($booking, input('omiseToken'));
                if ($attempt['status'] === 'pending' && $attempt['authorize_uri']) redirect($attempt['authorize_uri']);
                if ($attempt['status'] === 'successful') {
                    flash('success', 'ชำระเงินสำเร็จ ผู้เชี่ยวชาญได้รับการยืนยันนัดแล้ว');
                    redirect(url('account/consultations.php'));
                }
                $error = Payments::friendlyError($attempt['failure_message']);
            }
        } catch (OmiseApiError $ex) {
            error_log('[consultation-pay] ' . $ex->omiseCode . ': ' . $ex->getMessage());
            if ($action !== 'card' || !Payments::holdCard($ex, $selfUrl)) $error = Payments::friendlyError($ex->getMessage());
        } catch (Throwable $ex) {
            error_log('[consultation-pay] ' . $ex->getMessage());
            if ($action !== 'card' || !Payments::holdCard($ex, $selfUrl)) $error = 'ระบบชำระเงินขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้ง';
        }
    }
}

if ($omise && $omise->isConfigured() && $booking['status'] === 'payment_pending') {
    $booking = ConsultationPayments::syncBooking($bookingId, (int) $me['id']) ?? $booking;
    if ($booking['status'] === 'confirmed') {
        flash('success', 'ชำระเงินสำเร็จ ผู้เชี่ยวชาญได้รับการยืนยันนัดแล้ว');
        redirect(url('account/consultations.php'));
    }
}
$attempts = ConsultationPayments::attempts($bookingId);
$qr = ConsultationPayments::activePromptPay($bookingId);
$pageTitle = 'ชำระเงินค่าปรึกษาด่วน';
$activeNav = 'account';
$noindex = true;
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="section"><div class="container narrow-lg">
  <nav class="breadcrumb"><a href="<?= e(url('account/consultations.php')) ?>">นัดปรึกษาด่วนของฉัน</a><span>›</span><span>ชำระเงิน</span></nav>
  <div class="card">
    <h1 class="card-title">ชำระเงินค่าปรึกษาด่วน</h1>
    <p><strong><?= e($booking['office_name']) ?></strong> · <?= e(thai_date($booking['scheduled_at'])) ?> เวลา <?= e(date('H:i', strtotime($booking['scheduled_at']))) ?> น.</p>
    <div class="cart-total"><span>ยอดชำระ</span><strong>฿<?= number_format($booking['price_satang'] / 100) ?></strong></div>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($booking['status'] === 'confirmed'): ?>
      <div class="alert alert-success alert-act"><span>ชำระเงินแล้วและยืนยันนัดเรียบร้อย</span><a class="btn btn-sm btn-outline" href="<?= e(url('account/consultations.php')) ?>">ดูรายละเอียดนัด</a></div>
    <?php elseif ($booking['status'] !== 'payment_pending'): ?>
      <div class="alert alert-warn alert-act"><span>รายการนี้ไม่อยู่ในสถานะรอชำระเงิน</span><a class="btn btn-sm btn-outline" href="<?= e(url('account/consultations.php')) ?>">กลับไปดูนัดหมาย</a></div>
    <?php elseif (Payments::cardOnHold($selfUrl)): ?>
      <div class="alert alert-warn alert-act"><span><strong>ยังไม่ทราบผลการตัดบัตร</strong> เงินอาจถูกตัดไปแล้ว กรุณาอย่าจ่ายซ้ำ ระบบกำลังตรวจสอบกับผู้ให้บริการ กลับมาดูผลที่หน้านี้ในอีกประมาณ 10 นาที</span><a class="btn btn-sm btn-outline" href="<?= e($selfUrl) ?>">ตรวจสอบผลอีกครั้ง</a></div>
    <?php elseif ($provider === 'mock'): ?>
      <div class="alert alert-warn small"><strong>โหมดจำลอง:</strong> ปุ่มด้านล่างใช้จำลองการชำระเงิน ไม่ตัดเงินจริง</div>
      <form method="post" class="pay-actions"><?= csrf_field() ?><input type="hidden" name="action" value="mock_pay">
        <button class="btn btn-primary" name="method" value="promptpay">จำลอง: จ่ายด้วย PromptPay</button>
        <button class="btn btn-ghost" name="method" value="card">จำลอง: จ่ายด้วยบัตร</button>
      </form>
    <?php elseif ($omise && !$omise->isConfigured()): ?>
      <div class="alert alert-error">ระบบชำระเงินยังไม่พร้อมใช้งาน กรุณาลองใหม่ภายหลัง</div>
    <?php elseif ($omise): ?>
      <?php if ($omise->isTestMode()): ?><div class="alert alert-warn small">โหมดทดสอบของ Opn — ไม่มีการตัดเงินจริง</div><?php endif; ?>
      <div class="pay-methods">
        <div class="card pay-box" id="promptpay"><h2 class="h3">PromptPay QR</h2>
          <?php if ($qr): ?>
            <?php if ($qr['qr_uri']): ?><img class="qr-img" src="<?= e($qr['qr_uri']) ?>" alt="QR Code PromptPay"><?php endif; ?>
            <p><strong>฿<?= number_format($booking['price_satang'] / 100) ?></strong></p>
            <p id="consult-pay-wait" aria-live="polite">รอการชำระเงิน…</p>
          <?php else: ?>
            <form method="post"><?= csrf_field() ?><button class="btn btn-primary btn-block" name="action" value="promptpay">สร้าง QR สำหรับชำระเงิน</button></form>
          <?php endif; ?>
        </div>
        <div class="card pay-box"><h2 class="h3">บัตรเครดิต / เดบิต</h2>
          <p class="muted small">ข้อมูลบัตรส่งตรงถึง Opn Payments ไม่ผ่านเซิร์ฟเวอร์ของเรา</p>
          <form method="post" id="consult-card-form"><?= csrf_field() ?><input type="hidden" name="action" value="card"><input type="hidden" name="omiseToken">
            <button type="button" class="btn btn-primary btn-block" id="consult-card-btn" disabled>ชำระด้วยบัตร</button>
          </form>
        </div>
      </div>
      <script src="<?= e($GLOBALS['config']['payment']['omise']['js_url']) ?>"></script>
      <script<?= nonce_attr() ?>>
      (function () {
        var btn = document.getElementById('consult-card-btn'), form = document.getElementById('consult-card-form');
        if (window.OmiseCard) {
          OmiseCard.configure({ publicKey: <?= json_for_script($omise->publicKey()) ?> });
          btn.disabled = false;
          btn.addEventListener('click', function () {
            OmiseCard.open({
              amount: <?= (int) $booking['price_satang'] ?>, currency: 'THB', defaultPaymentMethod: 'credit_card',
              frameLabel: <?= json_for_script($GLOBALS['config']['app_name']) ?>, submitLabel: 'ชำระเงิน',
              onCreateTokenSuccess: function (token) {
                if (!/^tokn_/.test(token)) return;
                form.omiseToken.value = token; btn.disabled = true; btn.textContent = 'กำลังดำเนินการ…'; form.submit();
              }
            });
          });
        } else btn.textContent = 'โหลดระบบชำระด้วยบัตรไม่สำเร็จ กรุณารีเฟรช';
      })();
      </script>
    <?php else: ?>
      <div class="alert alert-error">ยังไม่ได้ตั้งค่าผู้ให้บริการรับชำระเงิน "<?= e($provider) ?>"</div>
    <?php endif; ?>
  </div>
</div></section>
<?php if ($booking['status'] === 'payment_pending' && $provider === 'omise' && $omise && $omise->isConfigured() && $attempts): ?>
<script<?= nonce_attr() ?>>
(function () {
  var statusUrl = <?= json_for_script(url('consultation-pay-status.php?booking=' . $bookingId)) ?>;
  var tick = function () {
    fetch(statusUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.status === 'confirmed') { location.href = data.redirect; return; }
        if (data.status === 'expired') { location.reload(); return; }
        window.setTimeout(tick, 4000);
      })
      .catch(function () { window.setTimeout(tick, 8000); });
  };
  window.setTimeout(tick, 4000);
})();
</script>
<?php endif; ?>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
