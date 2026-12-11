<?php
declare(strict_types=1);

/**
 * ยืนยันตัวตน 2 ขั้นด้วยรหัส 6 หลักจากแอป Authenticator (TOTP ตาม RFC 6238: SHA1, 30 วินาที)
 * ใช้ได้กับ Google Authenticator, Microsoft Authenticator, 1Password, Authy ฯลฯ
 */
final class TwoFactor
{
    public const PERIOD = 30;
    public const DIGITS = 6;
    public const WINDOW = 1;            // ยอมรับรหัสช่วงก่อน/หลัง 1 ช่วง (นาฬิกาโทรศัพท์คลาดเล็กน้อย)
    public const PENDING_TTL = 300;     // ต้องกรอกรหัสภายใน 5 นาทีหลังใส่รหัสผ่านถูก
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    // ---------- TOTP ----------

    public static function newSecret(): string
    {
        return self::b32encode(random_bytes(20));
    }

    public static function b32encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 5) as $chunk) $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    public static function b32decode(string $s): string
    {
        $s = strtoupper(preg_replace('/[\s=-]/', '', $s));
        $bits = '';
        foreach (str_split($s) as $c) {
            $i = strpos(self::B32, $c);
            if ($i === false) return '';
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $h = hash_hmac('sha1', pack('J', $step), self::b32decode($secret), true);
        $o = ord($h[19]) & 0x0f;
        $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
        return str_pad((string) ($n % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /** คืนช่วงเวลา (step) ที่รหัสตรง หรือ null; ไม่รับ step ที่ <= $lastStep (กันใช้รหัสซ้ำ) */
    public static function match(string $secret, string $code, ?int $lastStep = null, ?int $now = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== self::DIGITS || $secret === '') return null;
        $cur = intdiv($now ?? time(), self::PERIOD);
        for ($s = $cur - self::WINDOW; $s <= $cur + self::WINDOW; $s++) {
            if ($lastStep !== null && $s <= $lastStep) continue;
            if (hash_equals(self::code($secret, $s), $code)) return $s;
        }
        return null;
    }

    /** ลิงก์ otpauth:// สำหรับแอป (ใช้แทนการสแกน QR ได้บนมือถือ) */
    public static function uri(string $secret, string $account): string
    {
        $issuer = (string) ($GLOBALS['config']['app_name'] ?? 'AcctMarket');
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&digits=' . self::DIGITS . '&period=' . self::PERIOD;
    }

    /** แบ่งกุญแจเป็นกลุ่มละ 4 ตัวให้พิมพ์ตามง่าย */
    public static function pretty(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    // ---------- ผูกกับบัญชีผู้ใช้ ----------

    public static function enabled(int $userId): bool
    {
        $st = Database::pdo()->prepare('SELECT totp_enabled_at IS NOT NULL FROM users WHERE id = ?');
        $st->execute([$userId]);
        return (bool) $st->fetchColumn();
    }

    /** แอดมินต้องเปิด 2FA ก่อนใช้หน้าแอดมิน (ค่าเริ่มต้น: บังคับเมื่อ debug ปิด = ระบบจริง) */
    public static function requiredFor(array $user): bool
    {
        $req = $GLOBALS['config']['auth']['admin_2fa_required'] ?? null;
        return $user['role'] === 'admin' && ($req ?? !$GLOBALS['config']['debug']);
    }

    /** เปิดใช้: ต้องกรอกรหัสจากแอปที่ตั้งค่ากุญแจนี้แล้ว 1 ครั้งให้ถูก */
    public static function enable(int $userId, string $secret, string $code): bool
    {
        $step = self::match($secret, $code);
        if ($step === null) return false;
        Database::pdo()->prepare('UPDATE users SET totp_secret = ?, totp_enabled_at = NOW(), totp_last_step = ? WHERE id = ?')
            ->execute([$secret, $step, $userId]);
        return true;
    }

    public static function disable(int $userId): void
    {
        Database::pdo()->prepare('UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL, totp_last_step = NULL WHERE id = ?')
            ->execute([$userId]);
    }

    /** ตรวจรหัสของผู้ใช้ และบันทึกช่วงเวลาที่ใช้แล้ว (อัปเดตแบบมีเงื่อนไข → 2 คำขอพร้อมกันใช้รหัสเดียวกันไม่ได้) */
    public static function verifyUser(int $userId, string $code): bool
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT totp_secret, totp_last_step FROM users WHERE id = ? AND totp_enabled_at IS NOT NULL');
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!$row) return false;
        $last = $row['totp_last_step'] === null ? null : (int) $row['totp_last_step'];
        $step = self::match((string) $row['totp_secret'], $code, $last);
        if ($step === null) return false;
        $up = $pdo->prepare('UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)');
        $up->execute([$step, $userId, $step]);
        return $up->rowCount() === 1;
    }

    // ---------- ขั้นที่ 2 ของการเข้าสู่ระบบ ----------

    /** รหัสผ่านถูกแล้ว แต่ยังไม่ login จนกว่าจะกรอกรหัส 6 หลัก */
    public static function begin(int $userId, string $next): never
    {
        session_regenerate_id(true);
        $_SESSION['2fa_pending'] = ['uid' => $userId, 'at' => time(), 'next' => $next];
        redirect(url('login-2fa.php'));
    }

    /** user id ที่รอกรอกรหัสอยู่ (null = ไม่มี / หมดเวลา) */
    public static function pending(): ?array
    {
        $p = $_SESSION['2fa_pending'] ?? null;
        if (!is_array($p) || time() - (int) $p['at'] > self::PENDING_TTL) {
            unset($_SESSION['2fa_pending']);
            return null;
        }
        return $p;
    }
}
