<?php
declare(strict_types=1);

/**
 * เว็บมี error (หน้า 500) → บันทึกลง storage/logs/errors-YYYY-MM.log และส่งอีเมลแจ้งแอดมิน
 * - error เดิม (คลาส+ไฟล์+บรรทัด) แจ้งซ้ำไม่เกิน 1 ครั้งต่อ repeat_minutes และรวมไม่เกิน max_per_hour ฉบับ
 * - ฐานข้อมูลล่ม → ส่งตรงไม่ผ่านคิว
 * - ห้าม throw ออกไปเด็ดขาด (ถูกเรียกจาก exception handler)
 */
final class ErrorAlert
{
    public static function dir(): string
    {
        return getenv('ALERT_LOG_DIR') ?: APP_ROOT . '/storage/logs';   // ALERT_LOG_DIR: ชุดทดสอบใช้โฟลเดอร์ชั่วคราว
    }

    /** คืนรหัสอ้างอิง 8 ตัว (แสดงในหน้า 500 ให้ผู้ใช้แจ้งกลับได้) */
    public static function report(Throwable $ex): string
    {
        $sig = substr(md5(get_class($ex) . '|' . $ex->getFile() . '|' . $ex->getLine()), 0, 8);
        try {
            $info = [
                'ref'     => $sig,
                'time'    => date('Y-m-d H:i:s'),
                'type'    => get_class($ex),
                'message' => mb_substr($ex->getMessage(), 0, 1000),
                'where'   => self::rel($ex->getFile()) . ':' . $ex->getLine(),
                'url'     => PHP_SAPI === 'cli' ? 'cli: ' . implode(' ', array_map('strval', $GLOBALS['argv'] ?? [])) : (($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? '')),
                'ip'      => $_SERVER['REMOTE_ADDR'] ?? '-',
                'user'    => isset($_SESSION['user_id']) ? (string) $_SESSION['user_id'] : '-',
                'trace'   => mb_substr(str_replace(APP_ROOT, '', $ex->getTraceAsString()), 0, 3000),
            ];
            $dir = self::dir();
            if (!is_dir($dir)) @mkdir($dir, 0750, true);
            @file_put_contents("$dir/errors-" . date('Y-m') . '.log', json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
            if (self::shouldSend($sig)) self::send($info);
        } catch (Throwable $inner) {
            error_log('[alert] ' . $inner->getMessage());
        }
        return $sig;
    }

    /** ตรวจเพดานการแจ้ง (เก็บสถานะในไฟล์ ใช้ได้แม้ฐานข้อมูลล่ม) */
    private static function shouldSend(string $sig): bool
    {
        $cfg = $GLOBALS['config']['alerts'];
        $fh = @fopen(self::dir() . '/alert-state.json', 'c+');
        if (!$fh) return false;
        try {
            flock($fh, LOCK_EX);
            $state = json_decode((string) stream_get_contents($fh), true) ?: [];
            $now = time();
            $sent = array_values(array_filter($state['sent'] ?? [], fn($t) => $t > $now - 3600));
            $last = $state['sig'][$sig] ?? 0;
            $ok = $now - $last >= (int) $cfg['repeat_minutes'] * 60 && count($sent) < (int) $cfg['max_per_hour'];
            if ($ok) {
                $sent[] = $now;
                $state['sig'][$sig] = $now;
            }
            $state['sent'] = $sent;
            $state['sig'] = array_filter($state['sig'] ?? [], fn($t) => $t > $now - 86400);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($state));
            return $ok;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function recipients(): array
    {
        $list = array_filter(array_map('trim', explode(',', (string) $GLOBALS['config']['alerts']['email'])));
        if (!$list) {
            try {
                $list = Database::pdo()->query("SELECT email FROM users WHERE role = 'admin' AND deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);
            } catch (Throwable) {
                $list = [];
            }
        }
        if (!$list && $GLOBALS['config']['company']['email']) $list = [$GLOBALS['config']['company']['email']];
        return array_values(array_filter($list, fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL) && Auth::hasEmail($e)));
    }

    private static function send(array $info): void
    {
        $dbDown = $info['type'] === 'PDOException';
        foreach (self::recipients() as $to) {
            $vars = ['info' => $info, 'dbDown' => $dbDown];
            if ($dbDown || !Mail::queue($to, 'ผู้ดูแลระบบ', 'error_alert', $vars)) {
                try {
                    Mail::sendDirect($to, 'ผู้ดูแลระบบ', 'error_alert', $vars);
                } catch (Throwable $ex) {
                    error_log('[alert] send to ' . $to . ' failed: ' . $ex->getMessage());
                }
            }
        }
    }

    private static function rel(string $file): string
    {
        return ltrim(str_replace([APP_ROOT, '\\'], ['', '/'], $file), '/');
    }

    /** error ร้ายแรงที่ไม่ผ่าน exception handler (หน่วยความจำหมด, หมดเวลา ฯลฯ) */
    public static function fatalFromShutdown(): ?string
    {
        $e = error_get_last();
        if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) return null;
        return self::report(new ErrorException($e['message'], 0, $e['type'], $e['file'], $e['line']));
    }
}
