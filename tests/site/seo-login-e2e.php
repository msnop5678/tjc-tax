<?php
// ทดสอบ: robots/sitemap, หน้า privacy/terms, meta SEO, การจำกัดการล็อกอินผิด (นับใน DB แม้ไม่มีคุกกี้)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$base = 'http://localhost/acct_market';
$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg) use (&$ok, &$bad) { $cond ? $ok++ : $bad++; echo ($cond ? '✓ ' : '✗ '), $msg, "\n"; };
$get = function (string $path, ?array $post = null) use ($base): array {
    $ch = curl_init($base . '/' . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => false]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return [$code, $body];
};

[$c, $b] = $get('robots.txt');
$check($c === 200 && str_contains($b, 'Disallow: /acct_market/account/') && str_contains($b, 'Sitemap: '), 'robots.txt');
[$c, $b] = $get('sitemap.xml');
$x = @simplexml_load_string($b);
$check($c === 200 && $x && count($x->url) >= 6 && !str_contains($b, 'Fatal'), 'sitemap.xml เป็น XML ที่ถูกต้อง (' . ($x ? count($x->url) : 0) . ' URL)');
foreach (['privacy.php', 'terms.php'] as $p) { [$c, $b] = $get($p); $check($c === 200 && str_contains($b, '<h2>'), $p); }
[, $b] = $get('');
$check(str_contains($b, 'og:image') && str_contains($b, 'rel="canonical"') && !str_contains($b, 'noindex'), 'หน้าแรกมี og + canonical');
[, $b] = $get('login.php');
$check(str_contains($b, 'noindex'), 'หน้า login เป็น noindex');

// จำกัดการล็อกอิน: ยิงแบบไม่มีคุกกี้ (ทุกครั้งเป็น session ใหม่) ต้องยังถูกล็อก
$login = 'throttle-test-' . bin2hex(random_bytes(3));
$pdo = Database::pdo();
for ($i = 0; $i < Auth::THROTTLE_PER_LOGIN; $i++) Auth::recordLoginFailure($login, '127.0.0.1');
$check(Auth::loginLockedMinutes($login, '10.0.0.9') !== null, 'ผิดครบ ' . Auth::THROTTLE_PER_LOGIN . ' ครั้ง → บัญชีถูกล็อก แม้เปลี่ยน IP');
$check(Auth::loginLockedMinutes('other-' . $login, '10.0.0.9') === null, 'บัญชีอื่นยังล็อกอินได้');
Auth::clearLoginFailures($login);
$check(Auth::loginLockedMinutes($login, '10.0.0.9') === null, 'ล้างตัวนับหลังล็อกอินสำเร็จ');
for ($i = 0; $i < Auth::THROTTLE_PER_IP; $i++) Auth::recordLoginFailure("ipspray$i-$login", '10.0.0.77');
$check(Auth::loginLockedMinutes('anyone', '10.0.0.77') !== null, 'IP เดียวสุ่มหลายบัญชีครบ ' . Auth::THROTTLE_PER_IP . ' ครั้ง → IP ถูกล็อก');
$pdo->prepare("DELETE FROM login_attempts WHERE login LIKE ? OR ip = '10.0.0.77'")->execute(['%' . $login . '%']);

echo "\n$ok ผ่าน, $bad ไม่ผ่าน\n";
exit($bad ? 1 : 0);
