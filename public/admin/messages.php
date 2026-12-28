<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// แอดมิน: กล่องข้อความจากฟอร์มติดต่อเรา
$me = Auth::requireAdmin('messages');
$pdo = Database::pdo();
$show = input('show') === 'done' ? 'done' : 'new';
$back = url('admin/messages.php' . ($show === 'done' ? '?show=done' : ''));

if (is_post()) {
    verify_csrf();
    $to = input('action') === 'reopen' ? 'new' : 'done';
    $pdo->prepare('UPDATE contact_messages SET status = ? WHERE id = ?')->execute([$to, (int) input('id')]);
    flash('success', $to === 'done' ? 'ทำเครื่องหมายว่าจัดการแล้ว' : 'ย้ายกลับไปที่รอตอบ');
    redirect($back);
}

$st = $pdo->prepare('SELECT * FROM contact_messages WHERE status = ? ORDER BY id DESC LIMIT 200');
$st->execute([$show]);
$rows = $st->fetchAll();
$topics = contact_topics();
$pageTitle = 'ข้อความติดต่อ';
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="adm-head is-title"><?= $admTitleIcon() ?><div>
  <h2>ข้อความจากฟอร์มติดต่อเรา</h2>
</div></div>
<nav class="adm-subtabs" data-swap>
  <a href="<?= e(url('admin/messages.php')) ?>"<?= $show === 'new' ? ' class="active" aria-current="page"' : '' ?>>รอตอบ</a>
  <a href="<?= e(url('admin/messages.php?show=done')) ?>"<?= $show === 'done' ? ' class="active" aria-current="page"' : '' ?>>จัดการแล้ว</a>
</nav>

<?php if (!$rows): ?>
  <div class="card muted">ไม่มีข้อความ<?= $show === 'new' ? 'ที่รอตอบ' : '' ?></div>
<?php endif; ?>
<?php foreach ($rows as $r): ?>
  <div class="card msg-card" id="msg-<?= (int) $r['id'] ?>">
    <div class="msg-head">
      <span class="badge live"><?= e($topics[$r['topic']] ?? $r['topic']) ?></span>
      <strong><?= e($r['name']) ?></strong>
      <?php if ($r['email']): ?> <a class="pill-link is-out" href="mailto:<?= e($r['email']) ?>?subject=<?= rawurlencode('ตอบกลับ: ' . ($topics[$r['topic']] ?? '')) ?>"><?= e($r['email']) ?></a><?php endif; ?>
      <?php if ($r['phone']): ?> <a class="pill-link is-out" href="tel:<?= e($r['phone']) ?>"><?= e($r['phone']) ?></a><?php endif; ?>
      <?php if ($r['user_id']): ?> <a class="pill-link" href="<?= e(url('admin/user.php?id=' . (int) $r['user_id'])) ?>">ดูบัญชีผู้ใช้</a><?php endif; ?>
      <span class="muted small"><?= e(thai_date($r['created_at'])) ?></span>
    </div>
    <p class="msg-body"><?= nl2br(e($r['message'])) ?></p>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
      <?php if ($r['status'] === 'new'): ?>
        <button class="btn btn-primary btn-sm" name="action" value="done">✓ จัดการแล้ว</button>
      <?php else: ?>
        <button class="btn btn-ghost btn-sm" name="action" value="reopen">ย้ายกลับไปรอตอบ</button>
      <?php endif; ?>
    </form>
  </div>
<?php endforeach; ?>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
