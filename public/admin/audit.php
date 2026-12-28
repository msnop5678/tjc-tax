<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// แอดมิน: บันทึกการกระทำของแอดมิน (อ่านอย่างเดียว)
$me = Auth::requireAdmin('audit');
$pdo = Database::pdo();
$adminId = (int) input('admin') ?: null;
$action = preg_match('/^[\w-]{1,60}$/', input('action_f')) ? input('action_f') : '';
$rows = AdminLog::recent($adminId, $action, 300);
$admins = $pdo->query("SELECT DISTINCT u.id, u.display_name FROM admin_audit_log l JOIN users u ON u.id = l.admin_id ORDER BY u.display_name")->fetchAll();
$actions = $pdo->query('SELECT action, COUNT(*) n FROM admin_audit_log GROUP BY action ORDER BY n DESC')->fetchAll(PDO::FETCH_KEY_PAIR);
$noTwoFactor = $pdo->query("SELECT id, display_name FROM users WHERE role = 'admin' AND deleted_at IS NULL AND totp_enabled_at IS NULL")->fetchAll();
if (TwoFactor::requiredFor(['role' => 'admin'])) $noTwoFactor = [];   // ระบบจริง: แอดมินทุกคนถูกบังคับใช้รหัสทางอีเมลอยู่แล้ว

$pageTitle = 'บันทึกการกระทำของแอดมิน';
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="adm-head is-title"><?= $admTitleIcon() ?><div>
  <h2>บันทึกการกระทำของแอดมิน</h2>
  <p>ทุกคำสั่งในหน้าแอดมิน การดาวน์โหลดไฟล์โอนเงิน / ภ.ง.ด. และการเข้าสู่ระบบของแอดมิน (300 รายการล่าสุดตามเงื่อนไข)</p>
</div></div>

<?php if ($noTwoFactor): ?>
  <div class="alert alert-error">แอดมินที่ยังไม่เปิดยืนยันตัวตน 2 ขั้น:
    <?php foreach ($noTwoFactor as $i => $a): ?> <a class="pill-link" href="<?= e(url('admin/user.php?id=' . (int) $a['id'])) ?>"><?= e($a['display_name']) ?></a><?php endforeach; ?>
  </div>
<?php endif; ?>

<form method="get" class="adm-search" data-swap>
  <select name="admin" aria-label="แอดมิน">
    <option value="">แอดมินทุกคน</option>
    <?php foreach ($admins as $a): ?><option value="<?= (int) $a['id'] ?>"<?= $adminId === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['display_name']) ?></option><?php endforeach; ?>
  </select>
  <select name="action_f" aria-label="คำสั่ง">
    <option value="">ทุกคำสั่ง</option>
    <?php foreach ($actions as $k => $n): ?><option value="<?= e($k) ?>"<?= $action === $k ? ' selected' : '' ?>><?= e(AdminLog::label($k)) ?> (<?= (int) $n ?>)</option><?php endforeach; ?>
  </select>
  <button class="btn btn-primary btn-sm">กรอง</button>
</form>

<?php if (!$rows): ?><div class="adm-empty"><p>ยังไม่มีบันทึก</p></div><?php else: ?>
<div class="adm-table adm-cards table-wrap"><table class="data">
  <thead><tr><th>เวลา</th><th>แอดมิน</th><th>คำสั่ง</th><th>หน้า / รายการ</th><th>รายละเอียด</th><th>IP</th></tr></thead>
  <tbody>
  <?php $detailTh = ['reason' => 'เหตุผล', 'note' => 'หมายเหตุ', 'date' => 'วันที่', 'ref' => 'เลขอ้างอิง', 'status' => 'สถานะ', 'plan' => 'แพ็กเกจ', 'name' => 'ชื่อ'];
  foreach ($rows as $r): ?>
    <tr>
      <td class="nowrap"><?= e(thai_date($r['created_at'])) ?> <?= e(substr($r['created_at'], 11, 5)) ?></td>
      <td class="nowrap"><?= $r['admin_id'] ? '<a class="pill-link" href="' . e(url('admin/user.php?id=' . (int) $r['admin_id'])) . '">' . e($r['display_name']) . '</a>' : '<span class="muted">-</span>' ?></td>
      <td><?= e(AdminLog::label($r['action'])) ?></td>
      <td class="small"><?= e($r['page']) ?><?= $r['target_id'] !== null ? ' #' . e($r['target_id']) : '' ?></td>
      <td class="audit-detail"><?php
        $d = $r['detail'] !== null ? json_decode($r['detail'], true) : null;
        if (is_array($d)) { foreach ($d as $k => $v) echo '<div><strong>' . e($detailTh[$k] ?? (string) $k) . ':</strong> ' . e((string) $v) . '</div>'; }
        elseif ($r['detail'] !== null) echo e(preg_replace_callback('/(?<=[+-])[a-z_]+\b/', fn($x) => Team::label($x[0]), $r['detail']));
      ?></td>
      <td class="small muted"><?= e($r['ip']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
