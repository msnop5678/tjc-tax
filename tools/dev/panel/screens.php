<?php
// หน้าเทียบขนาดจอของแผง Dev (เรียกจาก actions.php) — ไม่โหลด bootstrap เพราะ CSP ของเว็บไม่ให้มี iframe
if (PHP_SAPI !== 'cli-server' || empty($devLocal)) exit;
$u = is_string($_GET['u'] ?? null) && preg_match('~^/(?![/\\\\])~', $_GET['u']) ? $_GET['u'] : '/';
$u = htmlspecialchars($u, ENT_QUOTES);
$icon = fn(string $d): string => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
// กว้าง => [ชื่อ, สูงสุด, ไอคอน]
$screens = [
    390 => ['มือถือ', 844, '<rect x="7" y="3" width="10" height="18" rx="2.5"/><path d="M11 18h2"/>'],
    1030 => ['แท็บเล็ต', 1373, '<rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M11 18h2"/>'],
    1280 => ['คอม', 1700, '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M9 20h6M12 16v4"/>'],
];
$all = implode(',', array_keys($screens));
$show = array_intersect(array_keys($screens), array_map('intval', explode(',', is_string($_GET['w'] ?? null) ? $_GET['w'] : ''))) ?: array_keys($screens);
?>
<!doctype html>
<html lang="th">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>เทียบขนาดจอ</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/__dev/panel.css">
<body class="screens">
<header>
  <div class="title"><small>แผง Dev · เทียบขนาดจอ</small><b><?= $u ?></b></div>
  <div class="pick">
    <?php foreach ($screens as $w => [$name, , $d]): ?>
      <button type="button" data-w="<?= $w ?>"><?= $icon($d) . $name ?></button>
    <?php endforeach ?>
    <button type="button" data-w="<?= $all ?>"><?= $icon('<rect x="2.5" y="7" width="4.5" height="11" rx="1"/><rect x="9" y="5" width="5" height="13" rx="1"/><rect x="16" y="5" width="6" height="13" rx="1"/>') ?>เทียบกัน</button>
  </div>
</header>
<main>
  <?php foreach ($screens as $w => [$name, $h, $d]): ?>
    <figure data-w="<?= $w ?>" style="--w:<?= $w ?>;--h:<?= $h ?>" hidden>
      <figcaption><?= $icon($d) ?><b><?= $name ?></b><?= $w ?> px <span></span></figcaption>
      <div><iframe title="<?= "$name $w px" ?>" data-src="<?= $u ?>"></iframe></div>
    </figure>
  <?php endforeach ?>
</main>
<script>
(function () {
  'use strict';
  var figures = document.querySelectorAll('figure'), now = '<?= implode(',', $show) ?>';
  function fit() {
    var shown = [].filter.call(figures, function (f) { return !f.hidden; });
    var sum = shown.reduce(function (n, f) { return n + Number(f.dataset.w); }, 0);
    var s = Math.min(1, (document.documentElement.clientWidth - 40 - 24 * (shown.length - 1) - 2 * shown.length) / sum);
    document.body.style.setProperty('--s', s);
    shown.forEach(function (f) { f.querySelector('figcaption span').textContent = s < 1 ? '· ' + Math.round(s * 100) + '%' : '· ขนาดจริง'; });
  }
  function show(w) {
    figures.forEach(function (f) {
      f.hidden = w.split(',').indexOf(f.dataset.w) < 0;
      var frame = f.querySelector('iframe');
      if (!f.hidden && !frame.src) frame.src = frame.dataset.src;   // โหลดเมื่อเปิดดูครั้งแรก
    });
    document.querySelectorAll('.pick button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.w === w)); });
    var q = new URLSearchParams(location.search);
    q.set('w', w);
    history.replaceState(null, '', '?' + q);
    fit();
  }
  document.querySelectorAll('.pick button').forEach(function (b) { b.onclick = function () { show(b.dataset.w); }; });
  window.addEventListener('resize', fit);
  show(now);
})();
</script>
