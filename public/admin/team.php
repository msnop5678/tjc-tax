<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

// ทีมงานและสิทธิ์: เพิ่มผู้ใช้คนใดก็ได้เป็นทีมงาน แล้วติ๊กสิทธิ์ทีละเมนู (ให้ได้ไม่เกินสิทธิ์ของตัวเอง)
$me = Auth::requireAdmin('team');
$mine = Team::grantable($me);

if (is_post()) {
    $uid = (int) input('user_id');
    $op = input('op');
    if ($op === 'remove') {
        $err = Team::remove($me, $uid);
        flash($err ? 'error' : 'success', $err ?? 'นำออกจากทีมงานแล้ว และส่งอีเมลแจ้งเจ้าตัวแล้ว');
        redirect(url('admin/team.php') . ($err ? '?id=' . $uid : ''));
    }
    if (in_array($op, ['add', 'save'], true)) {
        $posted = array_filter((array) ($_POST['perms'] ?? []), 'is_string');
        // สิทธิ์ที่ตัวเองไม่มี: ช่องถูกล็อก (ไม่ถูกส่งมา) → คงค่าเดิมของเขาไว้
        $st = Database::pdo()->prepare('SELECT perms FROM admin_team WHERE user_id = ?');
        $st->execute([$uid]);
        $old = ($o = $st->fetchColumn()) === false ? [] : explode(',', (string) $o);
        $perms = array_merge($posted, array_diff(Team::clean($old), $mine));   // Team::save ปฏิเสธถ้ามีสิทธิ์ที่ตัวเองไม่มีปนมา
        $err = Team::save($me, $uid, $perms, $op === 'add');
        flash($err ? 'error' : 'success', $err ?? ($op === 'add' ? 'เพิ่มทีมงานแล้ว — ส่งอีเมลแจ้งเจ้าตัวแล้ว เขาต้องเข้าสู่ระบบใหม่เพื่อใช้หลังบ้าน' : 'บันทึกสิทธิ์แล้ว และส่งอีเมลแจ้งเจ้าตัวแล้ว'));
        redirect(url('admin/team.php') . '?' . ($err && $op === 'add' ? 'add=' : 'id=') . $uid);
    }
    redirect(url('admin/team.php'));
}

$members = Team::members();
$q = input('q');
$found = $q !== '' ? Team::candidates($q) : [];

// แผงด้านขวา: ทีมงานที่เลือก (?id) หรือผู้ใช้ที่กำลังจะเพิ่ม (?add)
$sel = null;
$isNew = false;
if ($addId = (int) input('add')) {
    $st = Database::pdo()->prepare("SELECT id, email, display_name, role, totp_enabled_at FROM users WHERE id = ? AND deleted_at IS NULL AND role <> 'admin'");
    $st->execute([$addId]);
    if ($sel = $st->fetch() ?: null) {
        $isNew = true;
        $sel['owner'] = false;
        $sel['perm_list'] = [];
    }
}
if (!$sel) {
    $selId = (int) input('id');
    foreach ($members as $m) if ((int) $m['id'] === $selId) $sel = $m;
}
$roleOf = fn(array $m) => $m['owner'] ? 'เจ้าของระบบ' : Team::ROLES[Team::roleFor($m['perm_list'])][0];
$twoFaOn = fn(array $m) => !empty($m['totp_enabled_at']) || TwoFactor::requiredFor($m['owner'] ? ['role' => 'admin'] : ['team_perms' => 'x']);

$pageTitle = 'ทีมงานและสิทธิ์';
$activeNav = 'admin';
require APP_ROOT . '/src/views/layout_top.php';
?>
<div class="container">
  <div class="adm-head is-title"><?= $admTitleIcon() ?><div><h2>ทีมงานและสิทธิ์</h2><p>เลือกเมนูที่ทีมงานแต่ละคนใช้ได้ · ระบบบันทึกทุกการเปลี่ยนแปลงและส่งอีเมลแจ้งเจ้าตัว</p></div>
    <a class="btn btn-primary" id="adm-add-btn" aria-controls="adm-add" aria-expanded="<?= isset($_GET['q']) ? 'true' : 'false' ?>" href="?q=">+ เพิ่มทีมงาน</a></div>

  <section class="card team-add" id="adm-add"<?= isset($_GET['q']) ? '' : ' hidden' ?>>
    <h3>เพิ่มทีมงาน</h3>
    <form method="get" class="team-search" id="live-search">
      <input type="search" name="q" value="<?= e($q) ?>" autofocus autocomplete="off" placeholder="ค้นหาชื่อ อีเมล หรือเลข ID" aria-label="ค้นหาผู้ใช้ด้วยชื่อ อีเมล หรือเลข ID">
      <button class="btn btn-primary btn-sm">ค้นหา</button>
      <a class="btn btn-ghost btn-sm" id="adm-add-cancel" href="<?= e(url('admin/team.php')) ?>">ยกเลิก</a>
    </form>
    <div id="live-results" tabindex="-1">
      <?php if ($q !== '' && !$found): ?><p class="muted small"><?= mb_strlen($q) < 2 ? 'พิมพ์อย่างน้อย 2 ตัวอักษร' : 'ไม่พบผู้ใช้ที่ค้นหา หรืออยู่ในทีมงานแล้ว' ?></p><?php endif; ?>
      <?php foreach ($found as $f): $fs = Auth::side($f); ?>
        <div class="team-cand">
          <span class="ov-av" aria-hidden="true"><?= e(mb_substr($f['display_name'], 0, 1)) ?></span>
          <span class="ov-main"><strong><?= e($f['display_name']) ?></strong><span><?= e(Auth::loginName($f['email'])) ?> · ID <?= (int) $f['id'] ?></span></span>
          <span class="role-chip role-<?= e($fs) ?>"><?= e(Auth::SIDES[$fs]['label']) ?></span>
          <?php if (Auth::hasEmail($f['email'])): ?><a class="pill-link" href="?add=<?= (int) $f['id'] ?>">เลือก</a>
          <?php else: ?><span class="muted small">ยังไม่มีอีเมล</span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="muted small team-note">ทีมงานต้องมีอีเมลจริง เพราะเข้าสู่ระบบจากเครื่องใหม่ต้องกรอกรหัส 6 หลักที่ส่งไปทางอีเมล</p>
  </section>

  <div class="team-grid">
    <section class="card team-list">
      <h3>ทีมงานทั้งหมด <span class="users-n"><?= count($members) ?></span></h3>
      <div class="team-members">
        <?php foreach ($members as $m): $on = $sel && !$isNew && (int) $sel['id'] === (int) $m['id']; ?>
          <a class="team-member<?= $on ? ' is-sel' : '' ?>" href="?id=<?= (int) $m['id'] ?>"<?= $on ? ' aria-current="true"' : '' ?>>
            <span class="ov-av" aria-hidden="true"><?= e(mb_substr($m['display_name'], 0, 1)) ?></span>
            <span class="ov-main"><strong><?= e($m['display_name']) ?></strong><span><?= e(Auth::loginName($m['email'])) ?></span>
              <span class="team-meta"><span class="role-chip <?= $m['owner'] ? 'role-admin' : 'role-team' ?>"><?= e($roleOf($m)) ?></span> <?= $m['owner'] ? 'ทุกเมนู' : count($m['perm_list']) . ' เมนู' ?></span></span>
          </a>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="card team-edit" tabindex="-1">
      <?php if (!$sel): ?>
        <div class="adm-empty"><p>เลือกทีมงานจากรายการเพื่อดูและแก้สิทธิ์<br>หรือกด "+ เพิ่มทีมงาน" เพื่อเพิ่มคนใหม่</p></div>
      <?php else: $locked = $sel['owner'] || (int) $sel['id'] === (int) $me['id']; ?>
        <div class="team-who">
          <span class="ov-av" aria-hidden="true"><?= e(mb_substr($sel['display_name'], 0, 1)) ?></span>
          <div><h3><?= $isNew ? 'เพิ่ม ' : '' ?><?= e($sel['display_name']) ?></h3><p class="muted small"><?= e(Auth::loginName($sel['email'])) ?> · ฝั่ง<?= e(Auth::sideLabel($sel)) ?><?= !$isNew && !$sel['owner'] && $sel['added_by_name'] ? ' · เพิ่มโดย ' . e($sel['added_by_name']) : '' ?></p>
            <?php if (!$isNew): ?><p class="muted small">ยืนยันตัวตน 2 ขั้น: <?= $twoFaOn($sel) ? 'เปิด' : 'ปิด' ?> · ใช้หลังบ้านล่าสุด: <?= $sel['last_active'] ? e(thai_date($sel['last_active'])) : 'ยังไม่เคย' ?></p><?php endif; ?></div>
        </div>
        <?php if ($sel['owner']): ?>
          <p class="alert alert-info">เจ้าของระบบมีสิทธิ์ทุกเมนูเสมอ แก้ไขหรือนำออกจากหน้านี้ไม่ได้</p>
        <?php elseif ($locked): ?>
          <p class="alert alert-info">แก้สิทธิ์ของตัวเองไม่ได้ — ให้เจ้าของระบบหรือทีมงานคนอื่นแก้ให้</p>
        <?php endif; ?>

        <form method="post" id="team-form">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int) $sel['id'] ?>">
          <?php if (!$locked): ?>
            <fieldset class="team-roles">
              <legend>บทบาทสำเร็จรูป</legend>
              <?php $cur = $isNew ? '' : Team::roleFor($sel['perm_list']); foreach (Team::ROLES as $rk => [$rl, $rp]): ?>
                <label class="chip-radio"><input type="radio" name="role_preset" value="<?= e($rk) ?>" data-perms="<?= e(implode(',', $rp)) ?>"<?= $cur === $rk ? ' checked' : '' ?>><span><?= e($rl) ?></span></label>
              <?php endforeach; ?>
            </fieldset>
          <?php endif; ?>

          <div class="perm-groups">
          <?php foreach (Team::GROUPS as $gName => $gPerms): ?>
            <fieldset class="perm-group">
              <legend><?= e($gName) ?></legend>
              <?php foreach ($gPerms as $pk => [$pl, $pd]):
                  $has = in_array($pk, $sel['perm_list'], true);
                  $dis = $locked || !in_array($pk, $mine, true); ?>
                <label class="perm-row<?= $dis ? ' is-locked' : '' ?>">
                  <span class="perm-text"><strong><?= e($pl) ?></strong><span><?= e($pd) ?><?= !$locked && $dis ? ' — คุณไม่มีสิทธิ์นี้ จึงเปลี่ยนไม่ได้' : '' ?></span></span>
                  <input type="checkbox" class="switch" role="switch" name="perms[]" value="<?= e($pk) ?>"<?= $has ? ' checked' : '' ?><?= $dis ? ' disabled' : '' ?>>
                </label>
              <?php endforeach; ?>
            </fieldset>
          <?php endforeach; ?>
          </div>

          <?php if (!$locked): ?>
            <div class="team-actions">
              <button class="btn btn-primary" name="op" value="<?= $isNew ? 'add' : 'save' ?>"><?= $isNew ? 'เพิ่มเป็นทีมงาน' : 'บันทึกสิทธิ์' ?></button>
              <a class="btn btn-ghost" id="team-cancel" href="<?= e(url('admin/team.php')) ?>">ยกเลิก</a>
              <?php if (!$isNew): ?>
                <button class="btn btn-ghost team-remove" name="op" value="remove" formnovalidate data-confirm="นำ <?= e($sel['display_name']) ?> ออกจากทีมงาน? เขาจะเข้าหลังบ้านไม่ได้อีก">นำออกจากทีมงาน</button>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </section>
  </div>
</div>
<script<?= nonce_attr() ?>>
// เลือกบทบาทสำเร็จรูป → ติ๊กสิทธิ์ให้ / ติ๊กเองแล้วไม่ตรงชุดไหน → "กำหนดเอง"
(function () {
  var f = document.getElementById('team-form');
  if (!f) return;
  var boxes = f.querySelectorAll('input[name="perms[]"]');
  var radios = f.querySelectorAll('input[name="role_preset"]');
  radios.forEach(function (r) {
    r.addEventListener('change', function () {
      if (r.value === 'custom') return;
      var want = r.dataset.perms.split(',');
      boxes.forEach(function (b) { if (!b.disabled) b.checked = want.indexOf(b.value) >= 0; });
    });
  });
  boxes.forEach(function (b) {
    b.addEventListener('change', function () {
      var on = [];
      boxes.forEach(function (x) { if (x.checked) on.push(x.value); });
      if (on.indexOf('orders_refund') >= 0 && on.indexOf('orders_view') < 0) on.push('orders_view');
      var key = on.sort().join(',');
      radios.forEach(function (r) { r.checked = r.value === 'custom' ? false : r.dataset.perms.split(',').sort().join(',') === key; });
      if (![].some.call(radios, function (r) { return r.checked; })) f.querySelector('input[value="custom"]').checked = true;
    });
  });
})();
</script>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
