<?php
// ทดสอบสแกนมัลแวร์ไฟล์สินค้า (ClamAV) กับ clamd ปลอม (tests/support/fake-clamd.php)
// เปิดเว็บด้วย php -S (พอร์ต 8090) พร้อม SCANNER_DRIVER=clamd โดยไม่กระทบ Apache
// รัน: php tests/shop/scanner-e2e.php
declare(strict_types=1);
define('BASE', 'http://127.0.0.1:8090/');
const CLAMD_PORT = 3399;
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$mark = outbox_mark();
$testUsers = [];
$productIds = [];
$tmp = sys_get_temp_dir() . "/scan-$stamp";
@mkdir($tmp);
$clean = "$tmp/clean.csv";   file_put_contents($clean, "รายการ,จำนวน\nทดสอบ,1\n");
$bad   = "$tmp/bad.csv";     file_put_contents($bad, "a,b\nFAKE-MALWARE-FOR-TESTS,1\n");

$env = ['SCANNER_DRIVER' => 'clamd', 'CLAMD_HOST' => '127.0.0.1', 'CLAMD_PORT' => (string) CLAMD_PORT, 'SITE_URL' => 'http://127.0.0.1:8090',
        ...test_server_env(8090, CLAMD_PORT)];
$procs = [];
$procs[] = proc_open([PHP_BINARY, __DIR__ . '/../support/fake-clamd.php', '127.0.0.1:' . CLAMD_PORT], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $p1, dirname(__DIR__, 2), $env);
$procs[] = proc_open([PHP_BINARY, '-S', '127.0.0.1:8090', __DIR__ . '/../app-router.php'], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $p2, dirname(__DIR__, 2), $env);
for ($i = 0; $i < 50; $i++) { if (@file_get_contents(BASE . 'index.php') !== false && @fsockopen('127.0.0.1', CLAMD_PORT)) break; usleep(100000); }
$useDriver = function (string $driver, int $port = CLAMD_PORT) {
    $GLOBALS['config']['scanner'] = ['driver' => $driver, 'clamd_host' => '127.0.0.1', 'clamd_port' => $port, 'clamscan_bin' => 'clamdscan', 'timeout' => 10] + $GLOBALS['config']['scanner'];
};

try {
    echo "Scanner (clamd)\n";
    $useDriver('clamd');
    $r = Scanner::scan($clean);
    check('ไฟล์ปกติ → clean', $r['status'] === 'clean', json_encode($r, JSON_UNESCAPED_UNICODE));
    $r = Scanner::scan($bad);
    check('ไฟล์มีมัลแวร์ → infected + ชื่อมัลแวร์', $r['status'] === 'infected' && $r['detail'] === 'Test.Fake-Malware');
    $useDriver('clamd', 3398);   // ไม่มีอะไรฟังพอร์ตนี้
    check('clamd ไม่ทำงาน → error (ไม่ปล่อยผ่านว่าปกติ)', Scanner::scan($clean)['status'] === 'error');
    $useDriver('none');
    check('ไม่ได้ติดตั้ง → skipped', Scanner::scan($clean)['status'] === 'skipped' && !Scanner::enabled());

    echo "อัปโหลดผ่านหน้าเว็บ (สแกนทันที)\n";
    $seller = new Client();
    $email = "scan$stamp@example.com";
    $seller->get('register.php');
    test_register($seller, ['display_name' => 'ผู้ขายสแกน', 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $sid = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $sid;
    test_make_provider($sid);
    $pdo->exec("UPDATE users SET role = 'accountant' WHERE id = $sid");
    $cat = (int) $pdo->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
    $form = fn(string $t) => ['title' => "สแกน $t $stamp", 'category_id' => $cat, 'price' => '100', 'license_type' => 'single_business',
        'description' => str_repeat('ไฟล์ทดสอบการสแกนไวรัสของระบบ ', 3), 'action' => 'save'];
    $before = count(glob(APP_ROOT . '/storage/products/*/*/*'));
    $seller->get('account/product-edit.php');
    $seller->postMultipart('account/product-edit.php', $form('bad'), ['file' => [$bad, 'งบ.csv']]);
    check('อัปโหลดไฟล์มีมัลแวร์ → ถูกปฏิเสธพร้อมชื่อมัลแวร์', $seller->status === 200 && str_contains($seller->body, 'ตรวจพบมัลแวร์') && str_contains($seller->body, 'Test.Fake-Malware'));
    check('ไฟล์มัลแวร์ไม่ค้างในเครื่อง + ไม่สร้างสินค้า', count(glob(APP_ROOT . '/storage/products/*/*/*')) === $before
        && !$pdo->query("SELECT 1 FROM products WHERE seller_id = $sid")->fetchColumn());
    $newest = "SELECT f.*, p.id pid FROM product_files f JOIN products p ON p.id = f.product_id WHERE p.seller_id = $sid ORDER BY f.id DESC LIMIT 1";
    // สินค้าที่ไฟล์หายจากเครื่อง — สร้างก่อน เพื่อให้ถูกสแกนก่อนไฟล์มัลแวร์ด้านล่าง
    $seller->get('account/product-edit.php');
    $seller->postMultipart('account/product-edit.php', $form('gone'), ['file' => [$clean, 'หาย.csv']]);
    $gone = $pdo->query($newest)->fetch();
    $goneId = (int) $gone['pid'];
    $productIds[] = $goneId;
    unlink(Uploads::absolutePath($gone['storage_path']));
    $pdo->exec("UPDATE product_files SET scan_status = 'pending', scanned_at = NULL WHERE product_id = $goneId");
    $pdo->exec("UPDATE products SET status = 'pending' WHERE id = $goneId");

    $seller->get('account/product-edit.php');
    $seller->postMultipart('account/product-edit.php', $form('ok'), ['file' => [$clean, 'งบ.csv']]);
    $f = $pdo->query($newest)->fetch();
    if ($f) $productIds[] = (int) $f['pid'];
    check('ไฟล์ปกติ → บันทึกเป็น "ปกติ" พร้อมเวลาสแกน', $f && $f['scan_status'] === 'clean' && $f['scanned_at'] !== null, $f ? $f['scan_status'] : 'no file');

    echo "อนุมัติเมื่อยังไม่ได้ติดตั้ง ClamAV\n";
    $useDriver('none');
    $pid = (int) $f['pid'];
    $pdo->exec("UPDATE product_files SET scan_status = 'pending', scanned_at = NULL WHERE product_id = $pid");
    $pdo->exec("UPDATE products SET status = 'pending' WHERE id = $pid");
    check('อนุมัติได้', Shop::approve($pid));
    check('ไม่ตั้งสถานะ "ปกติ" ให้เองเมื่อไม่ได้สแกนจริง', $pdo->query("SELECT scan_status FROM product_files WHERE product_id = $pid")->fetchColumn() === 'pending');

    check('ไฟล์หายจากเครื่อง → ไม่อนุมัติ', !Shop::approve($goneId) && $pdo->query("SELECT status FROM products WHERE id = $goneId")->fetchColumn() === 'pending');

    echo "สแกนย้อนหลัง (tools/cron/scan-files.php)\n";
    // จำลองไฟล์ที่ขายอยู่แล้วถูกแทนที่ด้วยไฟล์มัลแวร์ (เช่น อัปโหลดก่อนติดตั้ง ClamAV)
    copy($bad, Uploads::absolutePath($f['storage_path']));
    $out = []; $code = 0;
    $envStr = 'set SCANNER_DRIVER=clamd&& set CLAMD_PORT=' . CLAMD_PORT . '&& ';
    exec($envStr . '"' . PHP_BINARY . '" "' . APP_ROOT . '/tools/cron/scan-files.php"', $out, $code);
    check('สคริปต์รายงานพบมัลแวร์', str_contains(implode("\n", $out), 'พบมัลแวร์ 1'), implode(' | ', $out));
    check('ไฟล์ที่หายนับเป็น error และยังสแกนไฟล์ที่เหลือต่อ', $code === 2 && preg_match('/error [1-9]/', implode("\n", $out)) === 1, "exit $code");
    check('ไฟล์ถูกตั้งเป็น infected', $pdo->query("SELECT scan_status FROM product_files WHERE product_id = $pid")->fetchColumn() === 'infected');
    check('สินค้าที่ขายอยู่ถูกซ่อนอัตโนมัติ', $pdo->query("SELECT status FROM products WHERE id = $pid")->fetchColumn() === 'hidden');
    check('แจ้งแอดมินทางอีเมล', (bool) $pdo->query("SELECT 1 FROM email_outbox WHERE id > $mark AND template = 'malware_found_admin'")->fetchColumn()
        || !$pdo->query("SELECT 1 FROM users WHERE role = 'admin' AND deleted_at IS NULL AND email NOT LIKE '%@noemail.invalid'")->fetchColumn());
    check('ไม่มีไฟล์ให้ดาวน์โหลด (ข้ามไฟล์ infected)', Shop::currentFile($pid) === null);

    echo "แอดมินอนุมัติสินค้าที่มีไฟล์มัลแวร์\n";
    $pdo->exec("UPDATE products SET status = 'pending' WHERE id = $pid");
    $admin = new Client();
    $aEmail = "scanadm$stamp@example.com";
    $admin->get('register.php');
    test_register($admin, ['display_name' => 'แอดมินสแกน', 'email' => $aEmail, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $aid = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($aEmail))->fetchColumn();
    $testUsers[] = $aid;
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $aid");
    $admin->get('admin/?tab=products');
    check('หน้ารอตรวจแสดงผลสแกน "พบมัลแวร์"', str_contains($admin->body, 'สแกนไวรัส: พบมัลแวร์') && str_contains($admin->body, 'Test.Fake-Malware'));
    $admin->post('admin/', ['action' => 'approve', 'id' => $pid]);
    $admin->follow();
    check('กดอนุมัติ → ถูกปฏิเสธ', str_contains($admin->body, 'ตรวจพบมัลแวร์') && $pdo->query("SELECT status FROM products WHERE id = $pid")->fetchColumn() === 'pending');
    $admin->get('admin/?tab=products');
    $admin->post('admin/', ['action' => 'approve', 'id' => $goneId]);
    $admin->follow();
    check('กดอนุมัติสินค้าที่ไฟล์หาย → บอกว่าไม่พบไฟล์', $admin->status === 200 && str_contains($admin->body, 'ไม่พบไฟล์ของสินค้านี้'));
} finally {
    foreach ($procs as $p) { proc_terminate($p); proc_close($p); }
    foreach ($productIds as $pid) {
        foreach ($pdo->query("SELECT storage_path FROM product_files WHERE product_id = $pid")->fetchAll() as $r) @unlink(APP_ROOT . '/storage/products/' . $r['storage_path']);
        $pdo->exec("DELETE FROM products WHERE id = $pid");
    }
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
    @unlink($clean); @unlink($bad); @rmdir($tmp);
}
finish();
