<?php
// รันเว็บด้วย php -S สำหรับทดสอบ (ตั้งค่าผ่าน environment ได้โดยไม่แตะ Apache)
// php -S 127.0.0.1:8090 tests/app-router.php
$public = dirname(__DIR__) . '/public';
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (!str_starts_with($path, '/acct_market/')) { http_response_code(404); return true; }
$rel = substr($path, strlen('/acct_market'));
if (str_contains($rel, '..')) { http_response_code(400); return true; }
$file = $public . $rel;
if (is_dir($file)) $file = rtrim($file, '/') . '/index.php';
if (!is_file($file)) { http_response_code(404); echo 'not found'; return true; }
if (str_ends_with($file, '.php')) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/acct_market' . substr($file, strlen($public));
    chdir(dirname($file));
    require $file;
    return true;
}
$types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
readfile($file);
return true;
