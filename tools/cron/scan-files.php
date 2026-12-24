<?php
// สแกนมัลแวร์ไฟล์สินค้าที่ยังไม่ได้สแกน (เช่น ไฟล์ที่อัปโหลดก่อนติดตั้ง ClamAV)
//   php tools/cron/scan-files.php           สแกนเฉพาะไฟล์ "ยังไม่สแกน"
//   php tools/cron/scan-files.php --all     สแกนทุกไฟล์ใหม่ (หลังอัปเดตฐานข้อมูลไวรัส) — ควรตั้ง cron วันละครั้ง
// ไฟล์ที่พบมัลแวร์: ดาวน์โหลดไม่ได้ทันที (download.php ข้ามไฟล์ infected) + แจ้งแอดมินทางอีเมล
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

if (!Scanner::enabled()) {
    fwrite(STDERR, "ยังไม่ได้ตั้งค่า scanner.driver (clamd / clamscan) ใน config\n");
    exit(1);
}
$pdo = Database::pdo();
if (in_array('--all', $argv, true)) {
    $pdo->exec("UPDATE product_files SET scan_status = 'pending' WHERE scan_status = 'clean'");
}
$before = array_column($pdo->query("SELECT id FROM product_files WHERE scan_status = 'infected'")->fetchAll(), 'id');
$r = Scanner::scanPending();
printf("ปกติ %d · พบมัลแวร์ %d · error %d\n", $r['clean'], $r['infected'], $r['error']);

$new = $pdo->query("SELECT f.id, f.file_name, f.scan_detail, p.id pid, p.title, p.status FROM product_files f JOIN products p ON p.id = f.product_id
                    WHERE f.scan_status = 'infected'" . ($before ? ' AND f.id NOT IN (' . implode(',', array_map('intval', $before)) . ')' : ''))->fetchAll();
foreach ($new as $f) {
    echo "  ! สินค้า #{$f['pid']} {$f['title']} — {$f['file_name']}: {$f['scan_detail']}\n";
    if ($f['status'] === 'approved') {   // ซ่อนสินค้าที่ขายอยู่ทันที รอแอดมินตรวจ
        $pdo->prepare("UPDATE products SET status = 'hidden' WHERE id = ?")->execute([$f['pid']]);
        Shop::logEvent((int) $f['pid'], null, 'malware_hidden', 'approved', 'hidden', 'ClamAV: ' . $f['scan_detail']);
    }
}
if ($new) {
    foreach ($pdo->query("SELECT email, display_name FROM users WHERE role = 'admin' AND deleted_at IS NULL") as $a) {
        Mail::queue($a['email'], $a['display_name'], 'malware_found_admin', ['files' => $new]);
    }
}
exit($r['error'] ? 2 : 0);
