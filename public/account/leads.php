<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
$profile = Accountants::findByUser((int) $me['id']);
if (!$profile) {
    flash('info', 'กรุณาสร้างโปรไฟล์สำนักงานก่อน');
    redirect('account/profile.php');
}
$aid = (int) $profile['id'];

if (is_post()) {
    verify_csrf();
    Accountants::setLeadStatus($aid, (int) input('lead_id'), input('status'));
    redirect(url('account/leads.php') . (input('filter') ? '?status=' . rawurlencode(input('filter')) : ''));
}

$statusLabels = ['new' => 'ใหม่', 'contacted' => 'ติดต่อแล้ว', 'closed' => 'ปิดงาน'];
$filter = array_key_exists(input('status'), $statusLabels) ? input('status') : null;
$leads = Accountants::leads($aid, $filter);
$counts = Accountants::leadCounts($aid);
$sourceLabels = ['directory' => 'ทำเนียบนักบัญชี', 'tax_calculator' => 'โปรแกรมคำนวณภาษี', 'other' => 'อื่น ๆ'];

$pageTitle = 'คำขอติดต่อจากลูกค้า';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero">
  <div class="container"><h1>คำขอติดต่อจากลูกค้า</h1></div>
</section>
<div class="container">
  <nav class="tabs" data-swap aria-label="กรองตามสถานะ">
    <a href="<?= e(url('account/leads.php')) ?>" <?= $filter === null ? 'class="active" aria-current="page"' : '' ?>>ทั้งหมด (<?= array_sum($counts) ?>)</a>
    <?php foreach ($statusLabels as $k => $label): ?>
      <a href="<?= e(url('account/leads.php?status=' . $k)) ?>" <?= $filter === $k ? 'class="active" aria-current="page"' : '' ?>><?= e($label) ?> (<?= (int) $counts[$k] ?>)</a>
    <?php endforeach; ?>
  </nav>

  <?php if (!$leads): ?>
    <div class="card empty"><p class="muted">ยังไม่มีคำขอติดต่อ</p></div>
  <?php endif; ?>

  <?php foreach ($leads as $l): ?>
    <div class="card lead lead-<?= e($l['status']) ?>">
      <div class="lead-head">
        <div>
          <strong><?= e($l['name']) ?></strong>
          <span class="badge"><?= e($statusLabels[$l['status']]) ?></span>
          <div class="muted small"><?= e(thai_date($l['created_at'])) ?> <?= e(date('H:i', strtotime($l['created_at']))) ?> · มาจาก<?= e($sourceLabels[$l['source']] ?? $l['source']) ?></div>
        </div>
        <form method="post" class="lead-status" data-ajax>
          <?= csrf_field() ?>
          <input type="hidden" name="lead_id" value="<?= (int) $l['id'] ?>">
          <input type="hidden" name="filter" value="<?= e((string) $filter) ?>">
          <select name="status" data-autosubmit aria-label="สถานะ">
            <?php foreach ($statusLabels as $k => $label): ?><option value="<?= e($k) ?>" <?= $k === $l['status'] ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
          <noscript><button class="btn btn-ghost">บันทึก</button></noscript>
        </form>
      </div>
      <p class="lead-contact">
        <?php if ($l['phone']): ?><a class="pill-link is-out" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $l['phone'])) ?>"><?= e($l['phone']) ?></a><?php endif; ?>
        <?php if ($l['email']): ?><a class="pill-link is-out" href="mailto:<?= e($l['email']) ?>"><?= e($l['email']) ?></a><?php endif; ?>
      </p>
      <?php if ($l['message']): ?><p class="prewrap"><?= e($l['message']) ?></p><?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
