<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$me = Auth::requireLogin(); $profile = Accountants::findByUser((int)$me['id']);
$isProvider = $profile !== null;
$error = null;
if (is_post()) {
    verify_csrf();
    try {
        if (!$isProvider) throw new InvalidArgumentException('หน้านี้ใช้ติดตามรายการนัดหมายของคุณ');
        if (input('action') === 'offer') { Consultations::saveOffer((int)$profile['id'], $_POST); flash('success', 'บันทึกการตั้งค่าปรึกษาด่วนแล้ว'); redirect('account/consultations.php'); }
        if (input('action') === 'booking') { Consultations::updateBooking((int)input('booking_id'), (int)$me['id'], input('status'), str_limit(input('meeting_url'),500), str_limit(input('provider_note'),2000)); flash('success', 'อัปเดตสถานะนัดหมายแล้ว'); redirect('account/consultations.php'); }
    } catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
}
$offer = $profile ? Consultations::offerForAccountant((int)$profile['id']) : null;
$bookings = $isProvider ? Consultations::providerBookings((int)$me['id']) : Consultations::customerBookings((int)$me['id']);
$status = ['payment_pending'=>'รอชำระเงิน','requested'=>'รอผู้เชี่ยวชาญตอบรับ','confirmed'=>'ยืนยันแล้ว','completed'=>'เสร็จสิ้น','cancelled'=>'ยกเลิก'];
$pageTitle = $isProvider ? 'ปรึกษาด่วน & นัดหมาย' : 'นัดปรึกษาด่วนของฉัน'; $activeNav='account'; $noindex=true;
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero has-action"><div class="container"><div><h1><?= e($pageTitle) ?></h1><p><?= $isProvider ? 'เปิดรับคิวรายครั้ง ตั้งราคา และจัดการนัดหมายวิดีโอคอล' : 'ติดตามคำขอปรึกษาและลิงก์เข้าวิดีโอคอล' ?></p></div><?php if(!$isProvider): ?><a class="btn btn-primary" href="<?= e(url('consultations.php')) ?>">จองปรึกษาด่วน</a><?php endif; ?></div></section>
<div class="container">
<?php if($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php ob_start(); ?>
<?php if($isProvider): ?><div class="card set-card consult-provider-settings"><h2 class="card-title">เปิดรับปรึกษาด่วน</h2><form method="post" class="set-inline"><?= csrf_field() ?><input type="hidden" name="action" value="offer">
 <label class="check"><input type="checkbox" name="is_active" value="1" <?= $offer && $offer['is_active'] ? 'checked' : '' ?>><span>เปิดรับจองคิวบนหน้า “ปรึกษาด่วน”</span></label>
 <label class="field"><span>ระยะเวลาต่อครั้ง</span><select name="duration_minutes"><option value="15" <?= $offer && (int)$offer['duration_minutes']===15?'selected':'' ?>>15 นาที</option><option value="30" <?= !$offer || (int)$offer['duration_minutes']===30?'selected':'' ?>>30 นาที</option></select></label>
 <label class="field"><span>ราคา (บาท)</span><input type="number" name="price_baht" min="390" max="990" value="<?= e((string)(($offer['price_satang'] ?? 39000)/100)) ?>" required></label>
 <label class="field set-span"><span>หัวข้อที่รับปรึกษา</span><input name="topics" maxlength="500" value="<?= e($offer['topics'] ?? '') ?>" placeholder="เช่น VAT, ภาษีร้านค้าออนไลน์, จดทะเบียนบริษัท"></label>
 <label class="field set-span"><span>แนะนำบริการ <small class="muted">(ไม่บังคับ)</small></span><textarea name="intro" rows="3" maxlength="2000"><?= e($offer['intro'] ?? '') ?></textarea></label>
 <button class="btn btn-primary">บันทึกการตั้งค่า</button></form></div><?php endif; ?>
<?php $settings = ob_get_clean(); $settingsFirst = !$bookings || !$offer; if ($settingsFirst) echo $settings; ?>
<?php if(!$bookings): ?><div class="card empty"><p class="muted">ยังไม่มีรายการนัดหมาย</p></div><?php else: ?><div class="card set-card consult-queue"><h2 class="card-title"><?= $isProvider ? 'คิวที่ได้รับ' : 'รายการนัดหมายของฉัน' ?></h2>
<?php foreach($bookings as $b): ?><article class="consult-booking"><div><strong><?= e($isProvider ? $b['customer_name'] : $b['office_name']) ?></strong><p><?= e(thai_date($b['scheduled_at'])) ?> · <?= e(date('H:i',strtotime($b['scheduled_at']))) ?> น. · <?= (int)$b['duration_minutes'] ?> นาที</p><p><b><?= e($b['topic']) ?></b><br><span class="muted prewrap"><?= e($b['question']) ?></span></p><?php if(!$isProvider && $b['meeting_url'] && $b['status']==='confirmed'): ?><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="<?= e($b['meeting_url']) ?>">เข้าห้องวิดีโอคอล</a><?php endif; ?><?php if(!$isProvider && $b['status']==='payment_pending'): ?><a class="btn btn-primary btn-sm" href="<?= e(url('consultation-pay.php?booking='.(int)$b['id'])) ?>">ชำระเงินเพื่อยืนยันนัด</a><?php endif; ?></div><div class="consult-booking-side"><span class="set-pill is-<?= $b['status']==='confirmed'||$b['status']==='completed'?'ok':($b['status']==='cancelled'?'warn':'wait') ?>"><?= e($status[$b['status']]) ?></span><strong>฿<?= number_format($b['price_satang']/100) ?></strong>
<?php if($isProvider): $done = in_array($b['status'], ['completed', 'cancelled'], true); if ($done): ?><details class="consult-done"><summary class="btn btn-sm btn-ghost">แก้ไขข้อความ</summary><?php endif; ?><form method="post" class="consult-manage"><?= csrf_field() ?><input type="hidden" name="action" value="booking"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>"><select name="status" aria-label="สถานะนัดหมาย"><?php
$providerStatuses = [
    'requested' => ['requested', 'payment_pending', 'cancelled'],
    'payment_pending' => ['payment_pending', 'cancelled'],
    'confirmed' => ['confirmed', 'completed'],
    'completed' => ['completed'],
    'cancelled' => ['cancelled'],
][$b['status']] ?? [$b['status']];
foreach ($providerStatuses as $s): ?><option value="<?= e($s) ?>" <?= $b['status']===$s?'selected':'' ?>><?= e($s === 'payment_pending' && $b['status'] === 'requested' ? 'รับคำขอและเปิดให้ชำระเงิน' : $status[$s]) ?></option><?php endforeach; ?></select><input name="meeting_url" type="url" aria-label="ลิงก์วิดีโอคอล" maxlength="500" placeholder="ลิงก์ Google Meet / Zoom" value="<?= e($b['meeting_url'] ?? '') ?>"><textarea name="provider_note" rows="2" aria-label="ข้อความถึงลูกค้า" maxlength="2000" placeholder="ข้อความถึงลูกค้า"><?= e($b['provider_note'] ?? '') ?></textarea><button class="btn btn-outline btn-sm">อัปเดต</button></form><?php if ($done): ?></details><?php endif; ?><?php elseif($b['provider_note']): ?><p class="small muted prewrap"><?= e($b['provider_note']) ?></p><?php endif; ?></div></article><?php endforeach; ?>
</div><?php endif; ?>
<?php if (!$settingsFirst) echo $settings; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
