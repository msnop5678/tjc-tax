<?php
declare(strict_types=1);

/**
 * สแกนมัลแวร์ไฟล์ที่ผู้ขายอัปโหลดด้วย ClamAV (ฟรี)
 *   driver = clamd     → ส่งไฟล์ให้ clamd ทาง TCP (INSTREAM) — เร็ว แนะนำบนเซิร์ฟเวอร์จริง
 *   driver = clamscan  → เรียกโปรแกรม clamscan / clamdscan
 *   driver = none      → ไม่สแกน (สถานะไฟล์คงเป็น "ยังไม่สแกน" ตามจริง ไม่ปลอมว่าปกติ)
 * ผลลัพธ์: ['status' => clean|infected|error|skipped, 'detail' => ชื่อมัลแวร์ หรือข้อความ error]
 */
final class Scanner
{
    private static function cfg(): array
    {
        return $GLOBALS['config']['scanner'];
    }

    public static function enabled(): bool
    {
        return in_array(self::cfg()['driver'], ['clamd', 'clamscan'], true);
    }

    public static function scan(string $path): array
    {
        if (!self::enabled()) return ['status' => 'skipped', 'detail' => 'ยังไม่ได้ติดตั้งโปรแกรมสแกน'];
        if (!is_file($path)) return ['status' => 'error', 'detail' => 'ไม่พบไฟล์'];
        try {
            return self::cfg()['driver'] === 'clamd' ? self::clamd($path) : self::clamscan($path);
        } catch (Throwable $ex) {
            error_log('[scanner] ' . $ex->getMessage());
            return ['status' => 'error', 'detail' => $ex->getMessage()];
        }
    }

    /** clamd INSTREAM: [ขนาด 4 ไบต์ big-endian][ข้อมูล]... ปิดด้วยขนาด 0 → ตอบ "stream: OK" หรือ "stream: <ชื่อ> FOUND" */
    private static function clamd(string $path): array
    {
        $c = self::cfg();
        $sock = @stream_socket_client("tcp://{$c['clamd_host']}:{$c['clamd_port']}", $errno, $errstr, 5);
        if (!$sock) throw new RuntimeException("เชื่อมต่อ clamd ไม่ได้: $errstr");
        stream_set_timeout($sock, (int) $c['timeout']);
        fwrite($sock, "zINSTREAM\0");
        $fh = fopen($path, 'rb');
        while (!feof($fh)) {
            $chunk = (string) fread($fh, 1 << 16);
            if ($chunk === '') break;
            fwrite($sock, pack('N', strlen($chunk)) . $chunk);
        }
        fclose($fh);
        fwrite($sock, pack('N', 0));
        $reply = trim((string) stream_get_contents($sock), "\0\r\n ");
        fclose($sock);
        if (preg_match('/:\s*(.+)\s+FOUND$/', $reply, $m)) return ['status' => 'infected', 'detail' => $m[1]];
        if (str_ends_with($reply, ': OK')) return ['status' => 'clean', 'detail' => null];
        throw new RuntimeException('clamd ตอบไม่ถูกต้อง: ' . str_limit($reply, 200));
    }

    /** clamscan / clamdscan: exit 0 = ปกติ, 1 = พบมัลแวร์, อื่นๆ = error */
    private static function clamscan(string $path): array
    {
        $proc = proc_open([self::cfg()['clamscan_bin'], '--no-summary', '--infected', $path], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('เรียก clamscan ไม่ได้');
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $code = proc_close($proc);
        if ($code === 0) return ['status' => 'clean', 'detail' => null];
        if ($code === 1) return ['status' => 'infected', 'detail' => preg_match('/:\s*(.+)\s+FOUND/', $out, $m) ? $m[1] : 'malware'];
        throw new RuntimeException("clamscan exit $code: " . str_limit(trim($out), 200));
    }

    /** สแกนไฟล์ของสินค้าที่ยังไม่ได้สแกน (ใช้ตอนอนุมัติ / รันซ้ำจาก tools/cron/scan-files.php) คืนจำนวนไฟล์ที่พบมัลแวร์ */
    public static function scanPending(?int $productId = null): array
    {
        $pdo = Database::pdo();
        $sql = "SELECT id, storage_path FROM product_files WHERE scan_status = 'pending'" . ($productId ? ' AND product_id = ' . $productId : '');
        $res = ['clean' => 0, 'infected' => 0, 'error' => 0, 'skipped' => 0];
        foreach ($pdo->query($sql)->fetchAll() as $f) {
            try {
                $r = self::scan(Uploads::absolutePath($f['storage_path']));
            } catch (RuntimeException) {   // ไฟล์หายจากเครื่อง: ข้ามไป ไม่ให้ไฟล์ที่เหลือไม่ถูกสแกน
                error_log("[scanner] missing file for product_files #{$f['id']}");
                $r = ['status' => 'error'];
            }
            $res[$r['status']]++;
            if (in_array($r['status'], ['clean', 'infected'], true)) {
                $pdo->prepare('UPDATE product_files SET scan_status = ?, scan_detail = ?, scanned_at = NOW() WHERE id = ?')
                    ->execute([$r['status'], $r['detail'], $f['id']]);
            }
        }
        return $res;
    }

    public static function hasInfected(int $productId): bool
    {
        $st = Database::pdo()->prepare("SELECT 1 FROM product_files WHERE product_id = ? AND scan_status = 'infected' LIMIT 1");
        $st->execute([$productId]);
        return (bool) $st->fetchColumn();
    }

    public const STATUS_TH = ['pending' => 'ยังไม่สแกน', 'clean' => 'ปกติ', 'infected' => 'พบมัลแวร์'];
}
