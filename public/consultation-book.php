<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$slug = input('slug'); $a = Accountants::findBySlug($slug); if (!$a) not_found();
$offer = Consultations::offerForAccountant((int)$a['id']); if (!$offer || !$offer['is_active']) not_found();
$me = Auth::user(); $self = url('consultation-book.php?slug='.rawurlencode($slug)); $error = null;
if (is_post()) {
  verify_csrf();
  if (!$me) redirect(url('login.php').'?next='.rawurlencode($self));
  if ((int)$me['id'] === (int)$a['user_id']) $error = 'ไม่สามารถจองคิวของตนเองได้';
  else try { Consultations::createBooking($offer, (int)$me['id'], $_POST); flash('success', 'ส่งคำขอจองคิวแล้ว รอผู้เชี่ยวชาญตอบรับก่อนชำระเงิน'); redirect(url('account/consultations.php')); } catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
}
$pageTitle='จองปรึกษาด่วนกับ '.$a['office_name']; $pageDescription='เลือกเวลาปรึกษาภาษีและบัญชีกับผู้เชี่ยวชาญ'; $activeNav='consultations'; $noindex=true;
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="section"><div class="container consult-book-wrap"><nav class="breadcrumb"><a href="<?= e(url('consultations.php')) ?>">ปรึกษาด่วน</a><span>›</span><span>จองเวลา</span></nav>
<div class="consult-book-head"><span class="acc-avatar xl"><?= e(mb_substr($a['office_name'],0,1)) ?></span><div><h1>ปรึกษากับ <?= e($a['office_name']) ?></h1><p class="muted"><?= e($offer['topics'] ?: 'บัญชีและภาษี') ?></p></div><div class="consult-price"><strong>฿<?= number_format($offer['price_satang']/100) ?></strong><span>/ <?= (int)$offer['duration_minutes'] ?> นาที</span></div></div>
<div class="consult-book-grid"><form method="post" class="card consult-form form-stack"><?= csrf_field() ?>
  <h2 class="card-title">เลือกช่วงเวลาและเล่าเคสของคุณ</h2><?php if($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <label class="field"><span>วันและเวลาที่สะดวก <small class="muted">จ.-ส. 09:00–19:00 น.</small></span><input type="datetime-local" name="scheduled_at" min="<?= e(date('Y-m-d\TH:i', (int) ceil((time() + 3660) / 900) * 900)) ?>" step="900" data-hours="09:00-<?= date('H:i', strtotime('19:00') - (int) $offer['duration_minutes'] * 60) ?>" data-closed="0" required></label>
  <label class="field"><span>หัวข้อที่ต้องการปรึกษา</span><input name="topic" maxlength="150" required placeholder="เช่น ได้หนังสือเชิญพบจากสรรพากร"></label>
  <label class="field"><span>รายละเอียด / คำถาม</span><textarea name="question" rows="6" maxlength="3000" required placeholder="ช่วยเล่าสถานการณ์ ตัวเลขหรือกำหนดเวลาสำคัญ เพื่อให้ผู้เชี่ยวชาญเตรียมตัวได้"></textarea></label>
  <label class="field"><span>เบอร์โทรสำหรับติดต่อ <small class="muted">(ไม่บังคับ)</small></span><input type="tel" name="contact_phone" value="<?= e($me['phone'] ?? '') ?>" maxlength="30"></label>
  <button class="btn btn-primary btn-block">ส่งคำขอจอง · ฿<?= number_format($offer['price_satang']/100) ?></button>
</form><aside class="card consult-summary"><h2 class="card-title">สิ่งที่จะได้รับ</h2><ul><li>วิดีโอคอลส่วนตัว <?= (int)$offer['duration_minutes'] ?> นาที</li><li>คำแนะนำเฉพาะเคสจากผู้เชี่ยวชาญ</li><li>ผู้เชี่ยวชาญยืนยันคิวและส่งลิงก์เข้าห้อง</li></ul><p class="muted small">การส่งคำขอจะยังไม่ยืนยันเวลาจนกว่าชำระเงินและผู้เชี่ยวชาญตอบรับ</p><?php if($offer['intro']): ?><hr><p class="prewrap"><?= e($offer['intro']) ?></p><?php endif; ?></aside></div>
</div></section>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
