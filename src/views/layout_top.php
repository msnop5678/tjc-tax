<?php
/** @var string $pageTitle */
/** @var string $pageDescription */
/** @var string $activeNav */
$activeNav ??= '';
$me = Auth::user();
?><!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($pageDescription ?? '') ?>">
<?php
// SEO: canonical + Open Graph. หน้าส่วนตัว (บัญชี/แอดมิน/ชำระเงิน) ไม่ให้ index
$reqPath  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = rtrim($GLOBALS['config']['base_url'], '/');
$relPath  = ltrim(substr($reqPath, strlen($basePath)), '/');
$noindex  = $noindex ?? (bool) preg_match('#^(account|admin|api|webhooks)/|^(cart|checkout|pay[\w-]*|download|login(-2fa)?|register|logout|forgot-password|reset-password)\.php$#', $relPath);
$keepQs   = array_intersect_key($_GET, array_flip(['slug', 'province', 'category', 'page']));   // ตัด query ที่ไม่ทำให้เนื้อหาต่าง
$canonical = abs_url($relPath) . ($keepQs ? '?' . http_build_query($keepQs) : '');
$ogImage  = $ogImage ?? abs_url('assets/img/og-default.png');
?>
<?php if ($noindex): ?>  <meta name="robots" content="noindex, nofollow">
<?php else: ?>  <link rel="canonical" href="<?= e($canonical) ?>">
<?php endif; ?>
  <meta property="og:site_name" content="<?= e($GLOBALS['config']['app_name']) ?>">
  <meta property="og:locale" content="th_TH">
  <meta property="og:type" content="<?= e($ogType ?? 'website') ?>">
  <meta property="og:title" content="<?= e($pageTitle) ?>">
  <meta property="og:description" content="<?= e($pageDescription ?? '') ?>">
  <meta property="og:url" content="<?= e($canonical) ?>">
  <meta property="og:image" content="<?= e($ogImage) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="icon" href="<?= e(url('assets/img/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="icon" href="<?= e(url('assets/img/favicon-32.png')) ?>" sizes="32x32" type="image/png">
  <link rel="apple-touch-icon" href="<?= e(url('assets/img/apple-touch-icon.png')) ?>">
  <link rel="manifest" href="<?= e(url('site.webmanifest')) ?>">
  <meta name="theme-color" content="#ffffff">
  <?= stylesheets() ?>
  <script src="<?= e(asset('js/pickers.js')) ?>" defer></script>
  <script src="<?= e(asset('js/site.js')) ?>" defer></script>
</head>
<body>
<?php
$icon = [
    'user' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg>',
    'cart' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L20 8H6.2"/><circle cx="9.5" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/></svg>',
    'logout' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/><path d="M10 8l-4 4 4 4M6 12h10"/></svg>',
    'shield' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/></svg>',
];
$navLinks = [
    'home'          => ['', 'หน้าแรก'],
    'tax'           => ['tax-calculator.php', 'คำนวณภาษี'],
    'accountants'   => ['accountants.php', 'หานักบัญชี'],
    'shop'          => ['shop.php', 'ร้านไฟล์บัญชี'],
    'consultations' => ['consultations.php', 'ปรึกษาด่วน'],
];
?>
<header class="site-header">
  <div class="container nav<?= $me ? ' has-user' . ($me['role'] === 'admin' ? ' is-admin' : '') : '' ?>">
    <a class="brand" href="<?= e(url('')) ?>"><span class="brand-mark" aria-hidden="true"><img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="36" height="36"></span> <span class="brand-text"><?= e($GLOBALS['config']['app_name']) ?></span></a>
    <nav class="main-nav" aria-label="เมนูหลัก">
      <?php foreach ($navLinks as $navKey => [$navHref, $navLabel]): ?>
        <a href="<?= e(url($navHref)) ?>" class="<?= $activeNav === $navKey ? 'active' : '' ?>"><?= e($navLabel) ?></a>
      <?php endforeach; ?>
    </nav>
    <nav class="nav-actions" aria-label="บัญชีผู้ใช้">
      <?php if ($me): ?>
        <?php if ($me['role'] === 'admin'): ?>
          <a href="<?= e(url('admin/')) ?>" class="icon-link <?= in_array($activeNav, ['admin', 'account'], true) ? 'active' : '' ?>" title="หลังบ้าน (ผู้ดูแลระบบ)"><?= $icon['shield'] ?><span class="icon-text"><?= e(str_limit($me['display_name'], 18)) ?></span></a>
        <?php else: ?>
          <?php if (Team::isStaff($me)): ?><a href="<?= e(url('admin/')) ?>" class="icon-link <?= $activeNav === 'admin' ? 'active' : '' ?>" title="หลังบ้าน (ทีมงาน)"><?= $icon['shield'] ?></a><?php endif; ?>
          <a href="<?= e(url('account/')) ?>" class="icon-link <?= $activeNav === 'account' ? 'active' : '' ?>" title="บัญชีของฉัน · <?= e(Auth::SIDES[Auth::side($me)]['desc']) ?>"><?= $icon['user'] ?><span class="icon-text"><?= e(str_limit($me['display_name'], 18)) ?></span></a>
        <?php endif; ?>
      <?php else: ?>
        <a href="<?= e(url('login.php')) ?>" class="icon-link" title="เข้าสู่ระบบ"><?= $icon['user'] ?><span class="icon-text">เข้าสู่ระบบ</span></a>
      <?php endif; ?>
      <a href="<?= e(url('cart.php')) ?>" class="icon-link cart-link" aria-label="ตะกร้า"><?= $icon['cart'] ?><?php if ($cartN = Shop::cartCount()): ?><span class="cart-n"><?= $cartN ?></span><?php endif; ?></a>
      <?php if ($me): ?>
        <form method="post" action="<?= e(url('logout.php')) ?>" class="inline"><?= csrf_field() ?><button class="linklike logout-btn" title="ออกจากระบบ"><?= $icon['logout'] ?><span class="logout-text">ออกจากระบบ</span></button></form>
      <?php else: ?>
        <a href="<?= e(url('register.php')) ?>" class="btn-nav">สมัครสมาชิก</a>
      <?php endif; ?>
    </nav>
    <details class="nav-menu">
      <summary aria-label="เมนู"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path class="nm-open" d="M4 7h16M4 12h16M4 17h16"/><path class="nm-close" d="M6 6l12 12M18 6L6 18"/></svg></summary>
      <div class="nav-menu-panel" role="navigation" aria-label="เมนูทั้งหมด">
        <?php foreach ($navLinks as $navKey => [$navHref, $navLabel]): ?>
          <a href="<?= e(url($navHref)) ?>"<?= $activeNav === $navKey ? ' class="active" aria-current="page"' : '' ?>><?= e($navLabel) ?></a>
        <?php endforeach; ?>
        <div class="nav-menu-user">
          <?php if ($me): ?>
            <?php if (Team::isStaff($me)): ?><a href="<?= e(url('admin/')) ?>"<?= $activeNav === 'admin' ? ' class="active"' : '' ?>>หลังบ้าน</a><?php endif; ?>
            <a href="<?= e(url('account/')) ?>"<?= $activeNav === 'account' ? ' class="active"' : '' ?>>บัญชีของฉัน</a>
            <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button>ออกจากระบบ</button></form>
          <?php else: ?>
            <a class="btn btn-ghost" href="<?= e(url('login.php')) ?>">เข้าสู่ระบบ</a>
            <a class="btn btn-primary" href="<?= e(url('register.php')) ?>">สมัครสมาชิก</a>
          <?php endif; ?>
        </div>
      </div>
    </details>
  </div>
</header>
<?php
// หน้าบัญชีของฉัน / หน้าแอดมิน: เมนูด้านซ้าย + เนื้อหาด้านขวา (ปิด div ใน layout_bottom)
// แอดมินใช้เมนูหลังบ้านทั้งในหน้า /admin และ /account (ตั้งค่าบัญชี, สินค้าของเว็บ)
$sideNav = !$me || !in_array($activeNav, ['account', 'admin'], true) ? null
    : ($me['role'] === 'admin' || ($activeNav === 'admin' && Team::isStaff($me)) ? 'admin_nav.php' : ($activeNav === 'account' ? 'account_nav.php' : null));
$accountLayout = $sideNav !== null;
?>

<main<?= $accountLayout ? ' class="account-layout"' : '' ?>>
<?php if ($accountLayout): ?>
<div class="container acc-shell">
<?php require __DIR__ . '/' . $sideNav; ?>
<div class="acc-main">
<?php endif; ?>
<?php if ($me && EmailVerification::pending($me) && !str_starts_with($relPath, 'admin/')): ?>
  <div class="container"><div class="alert alert-warn verify-bar">
    <span>กรุณายืนยันอีเมล <strong><?= e($me['email']) ?></strong> — เราส่งลิงก์ไปให้แล้ว ต้องยืนยันก่อนสมัครเป็นผู้ให้บริการหรือลงขายไฟล์</span>
    <form method="post" action="<?= e(url('verify-email.php')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
      <button class="btn btn-ghost btn-sm">ส่งลิงก์ใหม่</button></form>
  </div></div>
<?php endif; ?>
<?php // แจ้งเตือนแบบป๊อปอัปมุมจอ (site.js ปิดเองหลังไม่กี่วินาที — ข้อผิดพลาดค้างไว้จนกดปิด) ?>
<div class="toast-stack" id="toast-stack" role="status" aria-live="polite">
<?php foreach (take_flash() as $flash): ?>
  <div class="alert alert-<?= e($flash['type']) ?>"><span class="alert-msg"><?= e($flash['message']) ?></span><button type="button" class="alert-x" aria-label="ปิดการแจ้งเตือน"></button></div>
<?php endforeach; ?>
</div>
