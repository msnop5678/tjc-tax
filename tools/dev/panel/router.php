<?php
// เปิดเว็บในเครื่องพร้อมแผง Dev
//   php -S 127.0.0.1:8090 tools/dev/panel/router.php
// แผงเข้าเป็นแอดมินได้โดยไม่ใช้รหัสผ่าน จึงทำงานเฉพาะ php -S ที่เปิดจากเครื่องนี้
// เว็บจริง (Apache/nginx) ไม่เรียกไฟล์นี้ และ public/ กับ src/ ไม่อ้างถึงแผง: ลบโฟลเดอร์นี้ได้โดยเว็บไม่เปลี่ยน
if (PHP_SAPI !== 'cli-server') exit("ใช้กับ php -S เท่านั้น\n");

$devLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '')   // กัน DNS rebinding
    && !isset($_SERVER['HTTP_X_FORWARDED_FOR']);                                                // กันเปิดผ่าน ngrok / proxy
if ($devLocal) {
    if (($_COOKIE['dev_live'] ?? '') === '1') {   // โหมดเว็บจริง: เฉพาะเบราว์เซอร์ที่เปิดไว้
        putenv('APP_DEBUG=0');
        putenv('ALERT_EMAIL=dev-admin@example.test');
    }
    $devPath = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    // ต่อท้ายหน้าเว็บที่เปิดในแท็บ (ไม่รวม iframe, fetch, ไฟล์ดาวน์โหลด) — ลงทะเบียนซ้อนเพื่อให้ทำงานหลังหน้า error ของเว็บ
    $devOwn = str_starts_with($devPath, '/__dev/');
    if (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document' && (!$devOwn || $devPath === '/__dev/error')) {
        // ให้เบราว์เซอร์ค้างภาพหน้าเดิมไว้จนแผงพร้อม แผงจึงไม่กระพริบตอนโหลดหน้าใหม่ (1 = ส่งต่อทันที ไม่กักเนื้อหาไว้)
        ob_start(fn(string $s) => preg_replace('~<head>~', '$0<link rel="expect" href="#tjc-dev-ready" blocking="render">', $s, 1) ?? $s, 1);
        register_shutdown_function(fn() => register_shutdown_function(function (): void {
            foreach (headers_list() as $h) {
                if (preg_match('~^(location|content-disposition):|^content-type:(?!\s*text/html)~i', $h)) return;
            }
            echo '<script src="/__dev/panel.js?v=' . filemtime(__DIR__ . '/panel.js') . '"></script><i id="tjc-dev-ready" hidden></i>';
        }));
    }
    if ($devOwn) {
        require __DIR__ . '/actions.php';
        return true;
    }
}
return require dirname(__DIR__, 3) . '/tests/app-router.php';
