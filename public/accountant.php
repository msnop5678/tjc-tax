<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$a = Accountants::findBySlug(input('slug'));
if (!$a) not_found();
$aid = (int) $a['id'];
$me = Auth::user();
$isOwner = $me && (int) $me['id'] === (int) $a['user_id'];
$selfUrl = url('accountant.php?slug=' . rawurlencode($a['slug']));

$leadErrors = [];
$lead = ['name' => $me['display_name'] ?? '', 'phone' => $me['phone'] ?? '', 'email' => isset($me['email']) && Auth::hasEmail($me['email']) ? $me['email'] : '', 'message' => ''];
$source = input('from') === 'tax' ? 'tax_calculator' : 'directory';
$reviewError = null;

if (is_post()) {
    verify_csrf();
    $action = input('action');

    if ($action === 'lead') {
        $lead = [
            'name'    => str_limit(input('name'), 150),
            'phone'   => str_limit(input('phone'), 30),
            'email'   => str_limit(mb_strtolower(input('email')), 191),
            'message' => str_limit(input('message'), 2000),
        ];
        $source = input('source') === 'tax_calculator' ? 'tax_calculator' : 'directory';
        $recent = array_filter($_SESSION['lead_times'] ?? [], fn($t) => $t > time() - 3600);

        if (input('website') !== '') {                 // honeypot: bot กรอกช่องที่ซ่อนไว้
            redirect($selfUrl . '&sent=1');
        }
        if ($lead['name'] === '') $leadErrors['name'] = 'กรุณากรอกชื่อ';
        if ($lead['phone'] === '' && $lead['email'] === '') $leadErrors['phone'] = 'กรุณากรอกเบอร์โทรหรืออีเมลอย่างน้อย 1 ช่อง';
        if ($lead['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{9,20}$/', $lead['phone'])) $leadErrors['phone'] = 'รูปแบบเบอร์โทรไม่ถูกต้อง';
        if ($lead['email'] !== '' && !filter_var($lead['email'], FILTER_VALIDATE_EMAIL)) $leadErrors['email'] = 'อีเมลไม่ถูกต้อง';
        if (empty($_POST['consent'])) $leadErrors['consent'] = 'กรุณายินยอมให้ส่งข้อมูลติดต่อให้สำนักงานนี้';
        if (count($recent) >= 5) $leadErrors['form'] = 'ส่งคำขอบ่อยเกินไป กรุณาลองใหม่ภายหลัง';

        if (!$leadErrors) {
            Accountants::addLead($aid, $lead + ['source' => $source]);
            Notify::newLead($aid, $lead + ['source' => $source]);
            $recent[] = time();
            $_SESSION['lead_times'] = $recent;
            redirect($selfUrl . '&sent=1#contact');
        }
    } elseif ($action === 'review') {
        if (!$me) redirect(url('login.php') . '?next=' . rawurlencode($selfUrl));
        $rating = (int) input('rating');
        $comment = str_limit(input('comment'), 1000);
        if ($isOwner) $reviewError = 'ไม่สามารถรีวิวสำนักงานของตัวเองได้';
        elseif ($rating < 1 || $rating > 5) $reviewError = 'กรุณาเลือกคะแนน 1–5 ดาว';
        elseif (Accountants::hasReviewed((int) $me['id'], $aid)) $reviewError = 'คุณรีวิวสำนักงานนี้แล้ว';
        else {
            Accountants::addReview((int) $me['id'], $aid, $rating, $comment);
            Notify::accountantReviewed($aid, (int) $me['id'], $rating, $comment);
            flash('success', 'ขอบคุณสำหรับรีวิว');
            redirect($selfUrl . '#reviews');
        }
    }
}

$services = Accountants::servicesWithPrice($aid);
$consultOffer = Consultations::offerForAccountant($aid);
$reviews = Accountants::reviews($aid);
$canReview = $me && !$isOwner && !Accountants::hasReviewed((int) $me['id'], $aid);
$location = trim(($a['district'] ? $a['district'] . ', ' : '') . $a['province']);

$pageTitle = $a['office_name'] . ' – สำนักงานบัญชี ' . $a['province'];
$pageDescription = str_limit($a['description'] ?: ($a['office_name'] . ' ให้บริการ ' . implode(', ', array_column($services, 'name')) . ' ใน' . $location), 160);
$activeNav = 'accountants';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="profile-hero">
  <div class="container">
    <nav class="breadcrumb" aria-label="เส้นทาง"><a href="<?= e(url('')) ?>">หน้าแรก</a><span aria-hidden="true">›</span>
      <a href="<?= e(url('accountants.php')) ?>">หานักบัญชี</a><span aria-hidden="true">›</span>
      <a href="<?= e(url('accountants.php?province=' . rawurlencode($a['province']))) ?>"><?= e($a['province']) ?></a></nav>
    <div class="profile-head">
      <div class="acc-avatar xl" aria-hidden="true"><?= e(mb_substr($a['office_name'], 0, 1)) ?></div>
      <div class="profile-info">
        <h1><?= e($a['office_name']) ?></h1>
        <div class="profile-loc">📍 <?= e($location) ?></div>
        <?php if ($a['rating_count'] > 0): ?>
          <div class="rating"><span class="stars"><?= stars((float) $a['rating_avg']) ?></span> <strong><?= number_format((float) $a['rating_avg'], 1) ?></strong> <a class="small" href="#reviews">(<?= (int) $a['rating_count'] ?> รีวิว)</a></div>
        <?php endif; ?>
        <div class="acc-badges">
          <?php if ($a['is_verified']): ?><span class="badge live">✓ ยืนยันตัวตนแล้ว</span><?php endif; ?>
          <?php // ใบอนุญาตแสดงเฉพาะโปรไฟล์ที่แอดมินตรวจแล้ว (ผู้ใช้พิมพ์เลขเองได้ ห้ามแสดงเหมือนเว็บรับรอง) ?>
          <?php if ($a['is_verified'] && $a['license_cpa']): ?><span class="badge">ผู้สอบบัญชีรับอนุญาต (CPA) เลขที่ <?= e($a['license_cpa']) ?></span><?php endif; ?>
          <?php if ($a['is_verified'] && $a['license_ta']): ?><span class="badge">ผู้สอบบัญชีภาษีอากร (TA) เลขที่ <?= e($a['license_ta']) ?></span><?php endif; ?>
        </div>
        <?php if ($pv = Providers::summaries([(int) $a['user_id']])[(int) $a['user_id']] ?? null): ?>
          <div class="acc-profile-work">
            <a class="work-badge work-<?= e($pv['work_type']) ?>" href="<?= e(url('accountants.php' . ($pv['work_type'] !== 'both' ? '?work=' . $pv['work_type'] : ''))) ?>"><?= e(Providers::workLabel($pv['work_type'])) ?></a>
            <?php foreach ($pv['positions'] as $pn): ?><span class="chip"><?= e($pn) ?></span><?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="profile-actions">
        <?php if ($consultOffer && $consultOffer['is_active']): ?><a class="btn btn-primary btn-lg" href="<?= e(url('consultation-book.php?slug=' . rawurlencode($a['slug']))) ?>">ปรึกษาด่วน ฿<?= number_format($consultOffer['price_satang'] / 100) ?></a><?php endif; ?>
        <a class="btn btn-primary btn-lg" href="#contact">ขอใบเสนอราคา</a>
        <?php if ($a['phone']): ?><a class="btn btn-outline" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $a['phone'])) ?>">📞 <?= e($a['phone']) ?></a><?php endif; ?>
        <?php if ($isOwner): ?><a class="btn btn-ghost" href="<?= e(url('account/profile.php')) ?>">แก้ไขข้อมูลสำนักงาน</a><?php endif; ?>
      </div>
    </div>
  </div>
</section>

<div class="container profile-layout">
  <div>
    <?php if ($a['description']): ?>
      <div class="card">
        <h2 class="card-title">เกี่ยวกับเรา</h2>
        <p class="prewrap"><?= e($a['description']) ?></p>
      </div>
    <?php endif; ?>

    <div class="card">
      <h2 class="card-title">บริการและราคาเริ่มต้น</h2>
      <ul class="service-prices">
        <?php foreach ($services as $s): ?>
          <li><span><?= e($s['name']) ?></span>
            <?= $s['price_from'] !== null ? '<span class="sp-price"><small>เริ่มต้น</small> ฿' . number_format((int) $s['price_from']) . '</span>' : '<span class="muted small">สอบถามราคา</span>' ?></li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="card" id="reviews">
      <h2 class="card-title">รีวิวจากลูกค้า<?php if ($a['rating_count'] > 0): ?> <span class="review-score"><span class="stars">★</span> <?= number_format((float) $a['rating_avg'], 1) ?> · <?= (int) $a['rating_count'] ?> รีวิว</span><?php endif; ?></h2>
      <?php if (!$reviews): ?><p class="muted">ยังไม่มีรีวิว</p><?php endif; ?>
      <?php foreach ($reviews as $r): ?>
        <div class="review">
          <div class="review-head"><span class="review-avatar" aria-hidden="true"><?= e(mb_substr($r['display_name'], 0, 1)) ?></span>
            <div><strong><?= e($r['display_name']) ?></strong><div class="small"><span class="stars"><?= stars((float) $r['rating']) ?></span> <span class="muted">· <?= e(thai_date($r['created_at'])) ?></span></div></div></div>
          <?php if ($r['comment']): ?><p class="prewrap"><?= e($r['comment']) ?></p><?php endif; ?>
        </div>
      <?php endforeach; ?>

      <?php if ($reviewError): ?><div class="alert alert-error"><?= e($reviewError) ?></div><?php endif; ?>
      <?php if ($canReview): ?>
        <form method="post" class="review-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="review">
          <h3 class="h4">เขียนรีวิว</h3>
          <div class="star-input" role="radiogroup" aria-label="คะแนน">
            <?php for ($i = 5; $i >= 1; $i--): ?>
              <input type="radio" name="rating" id="star<?= $i ?>" value="<?= $i ?>"><label for="star<?= $i ?>" title="<?= $i ?> ดาว">★</label>
            <?php endfor; ?>
          </div>
          <label class="field"><span>ความคิดเห็น (ไม่บังคับ)</span><textarea name="comment" rows="3" maxlength="1000"></textarea></label>
          <button class="btn btn-primary">ส่งรีวิว</button>
        </form>
      <?php elseif (!$me): ?>
        <p class="small"><a class="pill-link" href="<?= e(url('login.php') . '?next=' . rawurlencode($selfUrl . '#reviews')) ?>">เข้าสู่ระบบ</a> เพื่อเขียนรีวิว</p>
      <?php endif; ?>
    </div>
  </div>

  <aside class="profile-side" id="contact">
    <div class="card contact-card">
      <h2 class="card-title">ติดต่อสำนักงาน</h2>
      <?php if ($a['phone']): ?><p class="contact-line"><span class="ci" aria-hidden="true">📞</span><a class="pill-link is-out" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $a['phone'])) ?>"><?= e($a['phone']) ?></a></p><?php endif; ?>
      <?php if ($a['line_id']): ?><p class="contact-line"><span class="ci" aria-hidden="true">💬</span>LINE: <?= e($a['line_id']) ?></p><?php endif; ?>
      <?php if ($a['address']): ?><p class="contact-line small muted prewrap"><span class="ci" aria-hidden="true">📍</span><?= e($a['address']) ?></p><?php endif; ?>
    </div>

    <div class="card lead-card">
      <?php if (input('sent') === '1'): ?>
        <div class="alert alert-success">ส่งคำขอเรียบร้อย สำนักงานจะติดต่อกลับโดยเร็ว</div>
      <?php endif; ?>
      <h2 class="lead-title">ขอใบเสนอราคา / ให้ติดต่อกลับ<small>ฟรี สำนักงานจะติดต่อกลับโดยตรง</small></h2>
      <?php if (isset($leadErrors['form'])): ?><div class="alert alert-error"><?= e($leadErrors['form']) ?></div><?php endif; ?>
      <form method="post" action="<?= e($selfUrl) ?>#contact" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="lead">
        <input type="hidden" name="source" value="<?= e($source) ?>">
        <div class="hp" aria-hidden="true"><label>เว็บไซต์<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <label class="field"><span>ชื่อ</span><input type="text" name="name" value="<?= e($lead['name']) ?>" maxlength="150" required>
          <?php if (isset($leadErrors['name'])): ?><em class="error"><?= e($leadErrors['name']) ?></em><?php endif; ?></label>
        <label class="field"><span>เบอร์โทร</span><input type="tel" name="phone" value="<?= e($lead['phone']) ?>" maxlength="30">
          <?php if (isset($leadErrors['phone'])): ?><em class="error"><?= e($leadErrors['phone']) ?></em><?php endif; ?></label>
        <label class="field"><span>อีเมล</span><input type="email" name="email" value="<?= e($lead['email']) ?>" maxlength="191">
          <?php if (isset($leadErrors['email'])): ?><em class="error"><?= e($leadErrors['email']) ?></em><?php endif; ?></label>
        <label class="field"><span>รายละเอียดงาน</span><textarea name="message" rows="4" maxlength="2000" placeholder="เช่น บริษัทเปิดใหม่ ต้องการทำบัญชีรายเดือน มีเอกสารประมาณ 50 รายการ/เดือน"><?= e($lead['message']) ?></textarea></label>
        <label class="check small"><input type="checkbox" name="consent" value="1">
          <span>ยินยอมให้ส่งชื่อและข้อมูลติดต่อนี้ให้ <?= e($a['office_name']) ?> เพื่อติดต่อกลับ</span></label>
        <?php if (isset($leadErrors['consent'])): ?><em class="error"><?= e($leadErrors['consent']) ?></em><?php endif; ?>
        <button class="btn btn-primary btn-block">ส่งคำขอ</button>
      </form>
    </div>
  </aside>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
