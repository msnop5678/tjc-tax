<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// แอดมิน: แก้ไขรายการ "ตำแหน่ง / งานบัญชีที่ทำได้" ที่ผู้ให้บริการเลือกในฟอร์ม และใช้กรองในทำเนียบ
$me = Auth::requireAdmin('positions');
$back = url('admin/positions.php');
$error = null;
$newName = '';

if (is_post()) {
    verify_csrf();
    $id = (int) input('id');
    switch (input('action')) {
        case 'add':
            $newName = input('name');
            $error = Providers::savePosition(null, $newName);
            if (!$error) { flash('success', 'เพิ่มตำแหน่งแล้ว'); redirect($back); }
            break;
        case 'rename':
            $err = Providers::savePosition($id, input('name'));
            flash($err ? 'error' : 'success', $err ?? 'บันทึกชื่อตำแหน่งแล้ว');
            redirect($back);
        case 'up':
        case 'down':
            Providers::movePosition($id, input('action') === 'up' ? -1 : 1);
            redirect($back . '#pos-' . $id);
        case 'delete':
            $err = Providers::deletePosition($id);
            flash($err ? 'error' : 'success', $err ?? 'ลบตำแหน่งแล้ว');
            redirect($back);
    }
}

$rows = Providers::positionsWithCount();
$pageTitle = 'ตำแหน่งงานบัญชี';
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="adm-head is-title"><?= $admTitleIcon() ?><div>
  <h2>ตำแหน่ง / งานบัญชีที่ทำได้</h2>
  <p>รายการที่นักบัญชีเลือกในฟอร์มข้อมูลผู้ให้บริการ และใช้เป็นตัวกรอง "ตำแหน่ง" ในหน้าหานักบัญชี — เรียงลำดับตามที่แสดงในฟอร์ม</p>
</div></div>

<form method="post" class="card pos-add">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="add">
  <label class="field"><span>เพิ่มตำแหน่งใหม่</span>
    <input type="text" name="name" value="<?= e($newName) ?>" maxlength="150" placeholder="เช่น นักวิเคราะห์การเงิน" required>
    <?php if ($error): ?><em class="error"><?= e($error) ?></em><?php endif; ?></label>
  <button class="btn btn-primary">+ เพิ่ม</button>
</form>

<div class="adm-table adm-cards table-wrap"><table class="data pos-table">
  <thead><tr><th class="num">ลำดับ</th><th>ชื่อตำแหน่ง</th><th class="num">ผู้เลือก</th><th>จัดการ</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $i => $r): $pid = (int) $r['id']; ?>
    <tr id="pos-<?= $pid ?>">
      <td class="num">
        <div class="pos-move">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>"><button class="btn btn-sm btn-ghost" name="action" value="up" <?= $i === 0 ? 'disabled' : '' ?> aria-label="เลื่อนขึ้น">↑</button></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>"><button class="btn btn-sm btn-ghost" name="action" value="down" <?= $i === count($rows) - 1 ? 'disabled' : '' ?> aria-label="เลื่อนลง">↓</button></form>
        </div>
      </td>
      <td>
        <form method="post" class="pos-rename"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>"><input type="hidden" name="action" value="rename">
          <input type="text" name="name" value="<?= e($r['name']) ?>" maxlength="150" aria-label="ชื่อตำแหน่ง" required>
          <button class="btn btn-sm btn-outline">บันทึก</button></form>
      </td>
      <td class="num"><a class="pill-link is-out" href="<?= e(url('accountants.php?position=' . $pid)) ?>" target="_blank"><?= number_format((int) $r['used']) ?> คน</a></td>
      <td>
        <details class="pos-del">
          <summary class="btn btn-sm btn-ghost set-danger-link">ลบ</summary>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>">
            <p class="small"><?= (int) $r['used'] ? 'มีนักบัญชีเลือกตำแหน่งนี้ ' . (int) $r['used'] . ' คน — ตำแหน่งนี้จะถูกเอาออกจากโปรไฟล์ของทุกคน' : 'ยังไม่มีใครเลือกตำแหน่งนี้' ?></p>
            <button class="btn btn-sm btn-danger" name="action" value="delete">ยืนยันลบ</button></form>
        </details>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
