<?php
// รันเว็บด้วย php -S สำหรับทดสอบ (ตั้งค่าผ่าน environment ได้โดยไม่แตะ Apache)
// php -S 127.0.0.1:8090 tests/app-router.php
$public = dirname(__DIR__) . '/public';
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (str_contains($path, '..')) { http_response_code(400); return true; }
// เฉพาะชุดทดสอบ (APP_TEST_HOOKS=1): หน้าที่จงใจ throw เพื่อทดสอบหน้า 500 + แจ้งเตือน — Apache ไม่มีเส้นทางนี้
if (getenv('APP_TEST_HOOKS') === '1' && $path === '/__test_throw.php') {
    require dirname(__DIR__) . '/src/bootstrap.php';
    throw new RuntimeException('ทดสอบแจ้งเตือน error ' . ($_GET['n'] ?? ''));
}
$file = $public . $path;
if (is_dir($file)) $file = rtrim($file, '/') . '/index.php';
if (!is_file($file)) { http_response_code(404); echo 'not found'; return true; }
if (str_ends_with($file, '.php')) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = substr($file, strlen($public));
    chdir(dirname($file));
    require $file;
    return true;
}
$types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
readfile($file);
return true;
