<?php
// สำรองฐานข้อมูล (+ ไฟล์สินค้า/รูปที่อัปโหลด) ไว้ที่ storage/backups แล้วลบชุดเก่าเกิน --keep
//   php tools/cron/backup.php                 สำรองเฉพาะฐานข้อมูล (.sql.gz)
//   php tools/cron/backup.php --with-files    + ไฟล์ storage/products และ public/uploads (.tar.gz)
//   php tools/cron/backup.php --keep=30       เก็บไว้ 30 ชุดล่าสุด (ค่าเริ่มต้น 14)
// ตั้งเวลาให้รันทุกวัน: Windows Task Scheduler / Linux cron (เช่น 0 3 * * * php /path/tools/cron/backup.php --with-files)
// สำคัญ: คัดลอกไฟล์ใน storage/backups ออกไปเก็บนอกเครื่องด้วย (Google Drive / S3) เผื่อเครื่องเสีย
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$opts = getopt('', ['with-files', 'keep:']);
$keep = max(1, (int) ($opts['keep'] ?? 14));
$db   = $GLOBALS['config']['db'];
$dir  = APP_ROOT . '/storage/backups';
if (!is_dir($dir) && !mkdir($dir, 0770, true)) { fwrite(STDERR, "สร้างโฟลเดอร์ $dir ไม่ได้\n"); exit(1); }
$stamp = date('Ymd-His');

// ---- ฐานข้อมูล: mysqldump → gzip แบบสตรีม (ไม่โหลดทั้งก้อนเข้าหน่วยความจำ)
$dump = dirname(PHP_BINARY, 2) . '/mysql/bin/mysqldump.exe';   // XAMPP: อยู่ข้างโฟลเดอร์ php
if (!is_file($dump)) $dump = 'mysqldump';
$cmd = [$dump, '--host=' . $db['host'], '--port=' . $db['port'], '--user=' . $db['user'],
        '--single-transaction', '--routines', '--default-character-set=utf8mb4', $db['name']];
$sqlGz = "$dir/{$db['name']}-$stamp.sql.gz";
$env = getenv() + ['MYSQL_PWD' => (string) $db['pass']];   // ส่งรหัสผ่านทาง env ไม่โผล่ใน process list
$proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
if (!is_resource($proc)) { fwrite(STDERR, "เรียก mysqldump ไม่ได้\n"); exit(1); }
$gz = gzopen($sqlGz, 'wb6');
while (!feof($pipes[1])) gzwrite($gz, (string) fread($pipes[1], 1 << 16));
gzclose($gz);
$err = stream_get_contents($pipes[2]);
if (proc_close($proc) !== 0) {
    @unlink($sqlGz);
    fwrite(STDERR, "mysqldump ล้มเหลว: $err\n");
    exit(1);
}
printf("DB   %s (%s KB)\n", basename($sqlGz), number_format(filesize($sqlGz) / 1024));

// ---- ไฟล์ที่ผู้ใช้อัปโหลด (ไฟล์สินค้าที่ขาย + รูป)
if (isset($opts['with-files'])) {
    // ใช้ tar.gz ผ่าน PharData (มากับ PHP เสมอ ไม่ต้องเปิด extension zip)
    $tarPath = "$dir/files-$stamp.tar";
    $tar = new PharData($tarPath);
    $n = 0;
    foreach (['storage/products', 'public/uploads'] as $rel) {
        $base = APP_ROOT . '/' . $rel;
        if (!is_dir($base)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile()) continue;
            $tar->addFile($f->getPathname(), $rel . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1)));
            $n++;
        }
    }
    $tar->compress(Phar::GZ);
    unset($tar);
    @unlink($tarPath);
    printf("FILE %s (%d ไฟล์, %s KB)\n", basename("$tarPath.gz"), $n, number_format((is_file("$tarPath.gz") ? filesize("$tarPath.gz") : 0) / 1024));
}

// ---- ลบชุดเก่า
foreach (["{$db['name']}-*.sql.gz", 'files-*.tar.gz'] as $pattern) {
    $files = glob("$dir/$pattern") ?: [];
    rsort($files);   // ชื่อมีวันเวลา → เรียงใหม่สุดก่อน
    foreach (array_slice($files, $keep) as $old) { unlink($old); echo "ลบ  ", basename($old), "\n"; }
}
