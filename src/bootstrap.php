<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$GLOBALS['config'] = require APP_ROOT . '/config/config.php';

// เวลาไทยทั้ง PHP และ MySQL (XAMPP ตั้ง PHP เป็น Europe/Berlin ไว้ ทำให้เวลาเพี้ยน 6 ชม.)
date_default_timezone_set('Asia/Bangkok');

require_once APP_ROOT . '/src/Database.php';
require_once APP_ROOT . '/src/TaxRules.php';
require_once APP_ROOT . '/src/helpers.php';
require_once APP_ROOT . '/src/Auth.php';
require_once APP_ROOT . '/src/Accountants.php';
require_once APP_ROOT . '/src/Providers.php';
require_once APP_ROOT . '/src/Uploads.php';
require_once APP_ROOT . '/src/Scanner.php';
require_once APP_ROOT . '/src/Shop.php';
require_once APP_ROOT . '/src/SmtpTransport.php';
require_once APP_ROOT . '/src/Mail.php';
require_once APP_ROOT . '/src/Notify.php';
require_once APP_ROOT . '/src/PasswordReset.php';
require_once APP_ROOT . '/src/EmailVerification.php';
require_once APP_ROOT . '/src/AccountData.php';
require_once APP_ROOT . '/src/OmiseClient.php';
require_once APP_ROOT . '/src/Payments.php';
require_once APP_ROOT . '/src/Payouts.php';

if (PHP_SAPI !== 'cli') {
    $cfg = $GLOBALS['config'];
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';   // อยู่หลัง proxy / Cloudflare

    // บังคับ HTTPS (ยกเว้น webhook ที่ผู้ให้บริการยิงมา — ไม่ตาม redirect)
    if ($cfg['force_https'] && !$isHttps && !str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/webhooks/')) {
        header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }

    // security headers พื้นฐาน
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if ($isHttps && $cfg['force_https']) header('Strict-Transport-Security: max-age=31536000');

    // ระบบจริง: ซ่อนรายละเอียด error แล้วแสดงหน้า 500 สุภาพ (รายละเอียดไปอยู่ใน error log)
    if (!$cfg['debug']) {
        ini_set('display_errors', '0');
        set_exception_handler(function (Throwable $ex): void {
            error_log('[uncaught] ' . $ex);
            while (ob_get_level()) ob_end_clean();
            if (!headers_sent()) error_page(500);
            echo '<p>ระบบขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้ง</p>';
        });
    }
    unset($cfg, $isHttps);
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_name('acct_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $GLOBALS['config']['base_url'] . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}
