<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$me = Auth::requireLogin();
$p = Shop::find((int) input('product'));
if (!$p) not_found();
$pid = (int) $p['id'];
$uid = (int) $me['id'];

$isSeller = $uid === (int) $p['seller_id'];
$isAdmin = Team::can($me, 'products_review', 'products_manage');   // เจ้าของระบบ หรือทีมงานที่ตรวจ/จัดการสินค้า
$fileId = (int) input('file');   // แอดมินเลือกดาวน์โหลดเวอร์ชันเก่าได้ (ตรวจสอบย้อนหลัง)
$file = $isAdmin || $isSeller
    ? (Database::pdo()->query("SELECT * FROM product_files WHERE product_id = $pid" . ($isAdmin && $fileId ? " AND id = $fileId" : '') . ' ORDER BY version DESC LIMIT 1')->fetch() ?: null)
    : Shop::currentFile($pid);

if (!$isSeller && !$isAdmin) {
    if (!Shop::owns($uid, $pid)) {
        flash('error', 'คุณยังไม่ได้ซื้อไฟล์นี้');
        redirect(url('product.php?slug=' . rawurlencode($p['slug'])));
    }
    if (Shop::fileMissing($pid)) {   // ตรวจก่อนหักจำนวนครั้งดาวน์โหลด
        flash('error', 'ไฟล์นี้ไม่พร้อมให้ดาวน์โหลดชั่วคราว กรุณาติดต่อทีมงาน');
        redirect('account/purchases.php');
    }
    if (!Shop::consumeDownload($uid, $pid)) {
        flash('error', 'ดาวน์โหลดครบจำนวนครั้งที่กำหนดแล้ว กรุณาติดต่อทีมงาน');
        redirect('account/purchases.php');
    }
}
if (!$file) not_found();

try {
    $path = Uploads::absolutePath($file['storage_path']);
} catch (Throwable) {
    error_log("[download] missing file for product $pid");
    not_found();
}

$name = $file['file_name'];
$ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
if (trim(pathinfo($ascii, PATHINFO_FILENAME), '_') === '') {
    $ascii = 'file-' . $pid . '.' . pathinfo($name, PATHINFO_EXTENSION);
}

if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
