<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$offers = Consultations::liveOffers();
$pageTitle = 'ปรึกษาภาษีด่วน 15–30 นาที';
$pageDescription = 'จองวิดีโอคอลกับผู้เชี่ยวชาญด้านบัญชีและภาษี จ่ายรายครั้ง เริ่ม 390 บาท';
$activeNav = 'consultations';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="consult-hero"><div class="container">
  <span class="eyebrow">MICRO-CONSULTATION</span><h1>มีเรื่องภาษีด่วน<br><em>ถามผู้เชี่ยวชาญได้เลย</em></h1>
  <p>วิดีโอคอลสั้น กระชับ จ่ายเฉพาะครั้งที่ต้องการ เหมาะสำหรับเคสที่อยากได้คำตอบก่อนตัดสินใจ</p>
  <div class="consult-steps"><span>1 เลือกผู้เชี่ยวชาญ</span><span>2 เลือกเวลาที่สะดวก</span><span>3 รับคำตอบในวิดีโอคอล</span></div>
</div></section>
<section class="section"><div class="container">
  <div class="section-head"><h2>เลือกผู้เชี่ยวชาญที่พร้อมคุย</h2><p>ราคาและระยะเวลาชัดเจน ไม่มีข้อผูกมัดรายเดือน</p></div>
  <?php if (!$offers): ?><div class="card empty"><p class="muted">ผู้เชี่ยวชาญกำลังเปิดคิวปรึกษาเร็ว ๆ นี้</p></div><?php else: ?>
  <div class="consult-grid"><?php foreach ($offers as $o): ?>
    <article class="card consult-card"><div class="consult-card-top"><span class="acc-avatar" aria-hidden="true"><?= e(mb_substr($o['office_name'],0,1)) ?></span><div><h3><?= e($o['office_name']) ?></h3><p class="muted small"><?= e($o['province']) ?><?= $o['is_verified'] ? ' · ✓ ยืนยันตัวตน' : '' ?></p></div></div>
      <?php if ($o['topics']): ?><p class="consult-topics"><?= e($o['topics']) ?></p><?php endif; ?>
      <div class="consult-price"><strong>฿<?= number_format($o['price_satang']/100) ?></strong><span>/ <?= (int)$o['duration_minutes'] ?> นาที</span></div>
      <a class="btn btn-primary btn-block" href="<?= e(url('consultation-book.php?slug='.rawurlencode($o['slug']))) ?>">เลือกเวลาปรึกษา</a>
    </article>
  <?php endforeach; ?></div><?php endif; ?>
  <div class="consult-note"><strong>เรื่องที่คุยได้ เช่น</strong> ได้หนังสือจากสรรพากร · ขาย TikTok ควรจดบริษัทไหม · VAT และหัก ณ ที่จ่าย · วางแผนภาษีเบื้องต้น</div>
</div></section>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
