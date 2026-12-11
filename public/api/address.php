<?php
// รหัสไปรษณีย์ → รายการ ตำบล/อำเภอ/จังหวัด (ใช้ในฟอร์มข้อมูลผู้ให้บริการ)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=86400');
$zip = preg_replace('/\D/', '', (string) ($_GET['zip'] ?? ''));
echo json_encode(['zip' => $zip, 'items' => Providers::addressOptions($zip)], JSON_UNESCAPED_UNICODE);
