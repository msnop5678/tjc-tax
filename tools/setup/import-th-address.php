<?php
// นำเข้าข้อมูล ตำบล/อำเภอ/จังหวัด/รหัสไปรษณีย์ จาก database/data/th_addresses.json ลงตาราง th_addresses
// ใช้: php tools/setup/import-th-address.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require __DIR__ . '/../../src/bootstrap.php';

$file = APP_ROOT . '/database/data/th_addresses.json';
$rows = json_decode((string) file_get_contents($file), true);
if (!is_array($rows) || !$rows) exit("อ่านไฟล์ไม่ได้: $file\n");

$pdo = Database::pdo();
$pdo->beginTransaction();
$pdo->exec('DELETE FROM th_addresses');
$ins = $pdo->prepare('INSERT INTO th_addresses (subdistrict, district, province, postcode) VALUES (?, ?, ?, ?)');
foreach ($rows as $r) $ins->execute([$r[0], $r[1], $r[2], $r[3]]);
$pdo->commit();
echo 'นำเข้า ', count($rows), " แถว\n";
