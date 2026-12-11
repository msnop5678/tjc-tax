<?php
declare(strict_types=1);

/**
 * ยืนยันตัวตน 2 ขั้นด้วยรหัส 6 หลักที่ส่งไปทางอีเมลที่ใช้เข้าสู่ระบบ
 *  - ผู้ใช้ทั่วไปเลือกเปิดเองที่ account/security.php (users.totp_enabled_at = เวลาที่เปิด; ชื่อคอลัมน์คงไว้จากเวอร์ชันแอป)
 *  - แอดมินถูกบังคับใช้เสมอเมื่อ requiredFor() เป็นจริง (ระบบจริง) ไม่ต้องตั้งค่าก่อน
 * รหัสเก็บใน session เป็นค่า hash: อายุ 10 นาที ใช้ได้ครั้งเดียว กรอกผิดเกิน 5 ครั้งต้องขอรหัสใหม่
 */
final class TwoFactor
{
    public const DIGITS = 6;
    public const CODE_TTL = 600;        // รหัสมีอายุ 10 นาที
    public const PENDING_TTL = 900;     // ต้องยืนยันให้เสร็จภายใน 15 นาทีหลังใส่รหัสผ่านถูก
    public const RESEND_AFTER = 60;     // ขอรหัสใหม่ได้ทุก 60 วินาที
    public const MAX_TRIES = 5;

    public const PURPOSES = [
        'login'   => 'เข้าสู่ระบบ',
        'enable'  => 'เปิดยืนยันตัวตน 2 ขั้น',
        'disable' => 'ปิดยืนยันตัวตน 2 ขั้น',
        'register' => 'ยืนยันอีเมลเพื่อสมัครสมาชิก',   // ยังไม่มีบัญชี → uid = 0
        'email_change' => 'ยืนยันอีเมลใหม่ของบัญชี',     // ส่งไปที่อีเมลใหม่
    ];

    // ---------- สถานะของบัญชี ----------

    /** แอดมินต้องใช้ 2 ขั้นเสมอ (ค่าเริ่มต้น: บังคับเมื่อ debug ปิด = ระบบจริง, ตั้ง ADMIN_2FA=1/0 เพื่อบังคับ/ปิด) */
    public static function requiredFor(array $user): bool
    {
        $req = $GLOBALS['config']['auth']['admin_2fa_required'] ?? null;
        // เจ้าของระบบ และทีมงานหลังบ้าน (มีคีย์ team_perms ไม่เป็น null)
        $staff = ($user['role'] ?? '') === 'admin' || ($user['team_perms'] ?? null) !== null;
        return $staff && ($req ?? !$GLOBALS['config']['debug']);
    }

    /** บัญชีนี้ต้องกรอกรหัสจากอีเมลตอนเข้าสู่ระบบหรือไม่ ($user ต้องมี role และ totp_enabled_at) */
    public static function activeFor(array $user): bool
    {
        return !empty($user['totp_enabled_at']) || self::requiredFor($user);
    }

    public static function neededForId(int $userId): bool
    {
        $st = Database::pdo()->prepare('SELECT role, totp_enabled_at, (SELECT perms FROM admin_team t WHERE t.user_id = users.id) team_perms FROM users WHERE id = ?');
        $st->execute([$userId]);
        $u = $st->fetch();
        return $u ? self::activeFor($u) : false;
    }

    public static function enabled(int $userId): bool
    {
        $st = Database::pdo()->prepare('SELECT totp_enabled_at IS NOT NULL FROM users WHERE id = ?');
        $st->execute([$userId]);
        return (bool) $st->fetchColumn();
    }

    public static function enable(int $userId): void
    {
        Database::pdo()->prepare('UPDATE users SET totp_enabled_at = NOW(), totp_secret = NULL, totp_last_step = NULL WHERE id = ?')->execute([$userId]);
    }

    public static function disable(int $userId): void
    {
        Database::pdo()->prepare('UPDATE users SET totp_enabled_at = NULL, totp_secret = NULL, totp_last_step = NULL WHERE id = ?')->execute([$userId]);
        self::forgetAll($userId);
    }

    // ===== เครื่องที่จดจำไว้: กรอกรหัสครั้งแรกของเครื่อง แล้วเครื่องนั้นข้ามขั้นที่ 2 ได้ =====
    // คุกกี้ = selector:validator (เก็บเฉพาะ hash ของ validator ใน DB) — ล้างทั้งหมดเมื่อเปลี่ยนรหัสผ่าน / ปิด 2 ขั้น
    public const TRUST_DAYS = 30;
    public const TRUST_MAX = 10;   // ต่อบัญชี (เกินแล้วลบเครื่องที่ใช้ล่าสุดนานที่สุด)
    private const COOKIE = 'acct_device';

    private static function cookie(string $value, int $expires): void
    {
        if (headers_sent() || PHP_SAPI === 'cli') return;
        setcookie(self::COOKIE, $value, [
            'expires' => $expires, 'path' => $GLOBALS['config']['base_url'] . '/',
            'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https(),
        ]);
    }

    /** ชื่อเครื่องแบบอ่านง่ายจาก User-Agent เช่น "Chrome บน Windows" */
    public static function deviceLabel(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') => 'Firefox', str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari',
            default => 'เบราว์เซอร์',
        };
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone', str_contains($ua, 'iPad') => 'iPad', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'Mac', str_contains($ua, 'Linux') => 'Linux',
            default => 'อุปกรณ์ไม่ทราบชนิด',
        };
        return "$browser บน $os";
    }

    public static function trustDevice(int $userId): void
    {
        $pdo = Database::pdo();
        $sel = bin2hex(random_bytes(12));
        $val = bin2hex(random_bytes(32));
        $exp = time() + self::TRUST_DAYS * 86400;
        $pdo->prepare('INSERT INTO trusted_devices (user_id, selector, token_hash, label, ip, expires_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $sel, hash('sha256', $val), self::deviceLabel((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
                       (string) ($_SERVER['REMOTE_ADDR'] ?? ''), date('Y-m-d H:i:s', $exp)]);
        $pdo->prepare('DELETE FROM trusted_devices WHERE user_id = ? AND (expires_at < NOW() OR id NOT IN (
                         SELECT id FROM (SELECT id FROM trusted_devices WHERE user_id = ? ORDER BY last_used_at DESC, id DESC LIMIT ' . self::TRUST_MAX . ') keep))')
            ->execute([$userId, $userId]);
        self::cookie("$sel:$val", $exp);
    }

    /** selector ของคุกกี้เครื่องนี้ (ถ้ามี) */
    public static function currentSelector(): ?string
    {
        $c = (string) ($_COOKIE[self::COOKIE] ?? '');
        return preg_match('/^([a-f0-9]{24}):[a-f0-9]{64}$/', $c, $m) ? $m[1] : null;
    }

    /** เครื่องนี้เคยกรอกรหัสของบัญชีนี้แล้ว และยังไม่หมดอายุ */
    public static function isTrusted(int $userId): bool
    {
        $c = (string) ($_COOKIE[self::COOKIE] ?? '');
        if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $c, $m)) return false;
        $st = Database::pdo()->prepare('SELECT id, token_hash FROM trusted_devices WHERE selector = ? AND user_id = ? AND expires_at > NOW()');
        $st->execute([$m[1], $userId]);
        $row = $st->fetch();
        if (!$row || !hash_equals($row['token_hash'], hash('sha256', $m[2]))) return false;
        Database::pdo()->prepare('UPDATE trusted_devices SET last_used_at = NOW(), ip = ? WHERE id = ?')
            ->execute([(string) ($_SERVER['REMOTE_ADDR'] ?? ''), $row['id']]);
        return true;
    }

    public static function devices(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT id, selector, label, ip, created_at, last_used_at, expires_at FROM trusted_devices WHERE user_id = ? AND expires_at > NOW() ORDER BY last_used_at DESC');
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function forget(int $userId, int $deviceId): void
    {
        Database::pdo()->prepare('DELETE FROM trusted_devices WHERE id = ? AND user_id = ?')->execute([$deviceId, $userId]);
    }

    public static function forgetAll(int $userId): void
    {
        Database::pdo()->prepare('DELETE FROM trusted_devices WHERE user_id = ?')->execute([$userId]);
    }

    // ---------- รหัสทางอีเมล ----------

    private static function hash(int $userId, string $purpose, string $code): string
    {
        // รหัสเก็บใน session ฝั่งเซิร์ฟเวอร์อยู่แล้ว เก็บเป็น hash ไว้กันรหัสหลุดจากไฟล์ session
        return hash_hmac('sha256', "$userId|$purpose|$code", session_id());
    }

    /** วินาทีที่ต้องรอก่อนขอรหัสใหม่ได้ (0 = ขอได้เลย) */
    public static function resendWait(string $purpose): int
    {
        $o = $_SESSION['otp'][$purpose] ?? null;
        return $o ? max(0, (int) $o['sent'] + self::RESEND_AFTER - time()) : 0;
    }

    /**
     * สร้างรหัสใหม่แล้วส่งไปที่อีเมลของบัญชี — คืน null ถ้าสำเร็จ หรือข้อความ error
     * ส่งทันที (ไม่ผ่านคิว) เพราะผู้ใช้รออยู่หน้าจอ
     */
    public static function sendCode(int $userId, string $purpose): ?string
    {
        if (!isset(self::PURPOSES[$purpose])) return 'คำขอไม่ถูกต้อง';
        $st = Database::pdo()->prepare('SELECT email, display_name FROM users WHERE id = ? AND deleted_at IS NULL');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u || !Auth::hasEmail($u['email']) || !filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
            return 'บัญชีนี้ยังไม่มีอีเมล จึงส่งรหัสไม่ได้ — กรุณาเพิ่มอีเมลก่อน หรือติดต่อผู้ดูแลระบบ';
        }
        return self::sendCodeTo($userId, $u['email'], $u['display_name'], $purpose);
    }

    /** ส่งรหัสไปที่อีเมลที่ระบุ (ใช้ตอนสมัครสมาชิกที่ยังไม่มีบัญชี: uid = 0) */
    public static function sendCodeTo(int $userId, string $email, string $name, string $purpose): ?string
    {
        if (!isset(self::PURPOSES[$purpose])) return 'คำขอไม่ถูกต้อง';
        if ($w = self::resendWait($purpose)) return "ขอรหัสใหม่ได้อีกครั้งใน {$w} วินาที";
        $code = str_pad((string) random_int(0, 10 ** self::DIGITS - 1), self::DIGITS, '0', STR_PAD_LEFT);
        try {
            Mail::sendDirect($email, $name, 'login_code', [
                'code' => $code, 'purpose' => self::PURPOSES[$purpose], 'minutes' => intdiv(self::CODE_TTL, 60),
                'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'signup' => $purpose === 'register', 'emailChange' => $purpose === 'email_change',
            ]);
        } catch (Throwable $ex) {
            error_log('[2fa] send failed: ' . $ex->getMessage());
            return 'ส่งอีเมลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
        }
        // เครื่องพัฒนา (debug + mail driver = log) อีเมลไม่ได้ส่งจริง → แสดงรหัสบนหน้าจอแทน
        if (self::devShowsCode()) $_SESSION['otp_dev'][$purpose] = $code;
        $_SESSION['otp'][$purpose] = ['uid' => $userId, 'hash' => self::hash($userId, $purpose, $code), 'exp' => time() + self::CODE_TTL, 'sent' => time(), 'tries' => 0];
        return null;
    }

    /** ตรวจรหัส — ถูกแล้วใช้ซ้ำไม่ได้; ผิดเกิน MAX_TRIES ครั้ง รหัสนั้นใช้ไม่ได้อีก */
    public static function checkCode(int $userId, string $purpose, string $code): bool
    {
        $o = $_SESSION['otp'][$purpose] ?? null;
        $code = preg_replace('/\D/', '', $code);
        if (!$o || (int) $o['uid'] !== $userId || time() > (int) $o['exp'] || (int) $o['tries'] >= self::MAX_TRIES) return false;
        if (strlen($code) === self::DIGITS && hash_equals((string) $o['hash'], self::hash($userId, $purpose, $code))) {
            unset($_SESSION['otp'][$purpose], $_SESSION['otp_dev'][$purpose]);
            return true;
        }
        $_SESSION['otp'][$purpose]['tries'] = (int) $o['tries'] + 1;
        return false;
    }

    public static function devShowsCode(): bool
    {
        return !empty($GLOBALS['config']['debug']) && ($GLOBALS['config']['mail']['driver'] ?? '') === 'log';
    }

    /** กล่องแจ้งรหัสบนหน้าจอ (เฉพาะเครื่องพัฒนาที่ไม่ได้ส่งอีเมลจริง) */
    public static function devNotice(string $purpose): string
    {
        $code = self::devShowsCode() ? ($_SESSION['otp_dev'][$purpose] ?? null) : null;
        if (!$code) return '';
        return '<div class="alert alert-info otp-dev">โหมดทดสอบ: ระบบยังไม่ได้ตั้งค่า SMTP จึงไม่ได้ส่งอีเมลจริง — รหัสของคุณคือ <strong class="mono">'
            . e($code) . '</strong><br><small>ระบบจริงต้องตั้ง MAIL_DRIVER=smtp (ดู DEPLOY.md) กล่องนี้จะไม่แสดง</small></div>';
    }

    /** อีเมลแบบซ่อนบางส่วน เช่น so***@gmail.com */
    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($name, 0, 2) . str_repeat('•', max(2, min(6, mb_strlen($name) - 2))) . '@' . $domain;
    }

    // ---------- ขั้นที่ 2 ของการเข้าสู่ระบบ ----------

    /** รหัสผ่านถูกแล้ว แต่ยังไม่ login จนกว่าจะกรอกรหัส 6 หลักจากอีเมล */
    public static function begin(int $userId, string $next): never
    {
        session_regenerate_id(true);
        unset($_SESSION['otp']['login']);
        $_SESSION['2fa_pending'] = ['uid' => $userId, 'at' => time(), 'next' => $next];
        $_SESSION['2fa_send_error'] = self::sendCode($userId, 'login');
        redirect(url('login-2fa.php'));
    }

    /** ข้อมูลการเข้าสู่ระบบที่รอกรอกรหัสอยู่ (null = ไม่มี / หมดเวลา) */
    public static function pending(): ?array
    {
        $p = $_SESSION['2fa_pending'] ?? null;
        if (!is_array($p) || time() - (int) $p['at'] > self::PENDING_TTL) {
            unset($_SESSION['2fa_pending'], $_SESSION['otp']['login']);
            return null;
        }
        return $p;
    }
}
