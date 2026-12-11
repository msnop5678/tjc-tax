<?php
// เสิร์ฟเป็น /robots.txt ผ่าน .htaccess (ต้องอยู่ที่ราก domain ตอนขึ้นระบบจริง)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
$b = rtrim($GLOBALS['config']['base_url'], '/');
$private = ['account/', 'admin/', 'api/', 'webhooks/', 'cart.php', 'checkout.php', 'pay', 'download.php', 'login.php', 'register.php', 'logout.php', 'forgot-password.php', 'reset-password.php'];
echo "User-agent: *\n";
foreach ($private as $p) echo "Disallow: $b/$p\n";
echo "\nSitemap: " . abs_url('sitemap.xml') . "\n";
