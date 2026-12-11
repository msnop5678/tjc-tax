<?php
declare(strict_types=1);

/**
 * ยืนยันอีเมล: token สุ่ม 32 ไบต์ส่งทางอีเมล เก็บแค่ SHA-256 (แบบเดียวกับ PasswordReset)
 * ผูกกับอีเมล ณ ตอนส่ง — ใช้ได้ครั้งเดียว หมดอายุใน TTL ชั่วโมง
 */
final class EmailVerification
{
    public const TTL_HOURS = 48;
    public const MAX_PER_HOUR = 3;

    /** บัญชีนี้ต้องยืนยันอีเมลหรือไม่ (บัญชีชื่อผู้ใช้ไม่มีอีเมลให้ยืนยัน) */
    public static function pending(array $user): bool
    {
        return Auth::hasEmail($user['email']) && empty($user['email_verified_at']);
    }

    /** ส่งลิงก์ยืนยัน คืน false ถ้าส่งบ่อยเกินไป */
    public static function send(int $userId): bool
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id, email, display_name, email_verified_at FROM users WHERE id = ? AND deleted_at IS NULL');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u || !self::pending($u)) return true;

        return self::issue($userId, $u['email'], (string) $u['display_name'], 'verify');
    }

    /**
     * ขอเปลี่ยน/เพิ่มอีเมล: ส่งลิงก์ไปที่อีเมลใหม่ — อีเมลในบัญชีจะเปลี่ยนเมื่อกดลิงก์แล้วเท่านั้น
     * คืนข้อความ error หรือ null ถ้าส่งแล้ว
     */
    public static function requestChange(int $userId, string $newEmail): ?string
    {
        $newEmail = mb_strtolower(trim($newEmail));
        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL) || strlen($newEmail) > 191 || !Auth::hasEmail($newEmail)) return 'อีเมลไม่ถูกต้อง';
        $st = Database::pdo()->prepare('SELECT email, display_name FROM users WHERE id = ?');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u) return 'ไม่พบบัญชี';
        if ($u['email'] === $newEmail) return 'เป็นอีเมลเดิมของบัญชีนี้อยู่แล้ว';
        if (Auth::emailExists($newEmail)) return 'อีเมลนี้มีผู้ใช้แล้ว';
        return self::issue($userId, $newEmail, (string) $u['display_name'], 'change') ? null : 'ส่งลิงก์บ่อยเกินไป กรุณารอ 1 ชั่วโมงแล้วลองใหม่';
    }

    private static function issue(int $userId, string $email, string $name, string $purpose): bool
    {
        $pdo = Database::pdo();
        $recent = $pdo->prepare('SELECT COUNT(*) FROM email_verifications WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR');
        $recent->execute([$userId]);
        if ((int) $recent->fetchColumn() >= self::MAX_PER_HOUR) return false;

        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO email_verifications (user_id, email, purpose, token_hash, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? HOUR)')
            ->execute([$userId, $email, $purpose, hash('sha256', $token), self::TTL_HOURS]);
        Mail::queue($email, $name, 'verify_email', [
            'verifyUrl' => abs_url('verify-email.php?token=' . $token),
            'hours'     => self::TTL_HOURS,
            'isChange'  => $purpose === 'change',
        ]);
        return true;
    }

    /**
     * ยืนยันด้วย token คืน ['user_id' => int, 'purpose' => 'verify'|'change'] หรือ null
     *  - verify: อีเมลในบัญชีต้องยังเป็นอีเมลเดียวกับตอนส่ง
     *  - change: เปลี่ยนอีเมลในบัญชีเป็นอีเมลใหม่ (ถ้ายังไม่มีใครใช้) + แจ้งอีเมลเดิม
     */
    public static function confirm(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT v.id, v.user_id, v.email, v.purpose, u.email AS old_email, u.display_name
                FROM email_verifications v JOIN users u ON u.id = v.user_id
                WHERE v.token_hash = ? AND v.used_at IS NULL AND v.expires_at > NOW() AND u.deleted_at IS NULL
                  AND (v.purpose = 'change' OR u.email = v.email) FOR UPDATE");
            $st->execute([hash('sha256', $token)]);
            $row = $st->fetch();
            if (!$row || ($row['purpose'] === 'change' && Auth::emailExists($row['email']))) { $pdo->rollBack(); return null; }
            if ($row['purpose'] === 'change') {
                $pdo->prepare('UPDATE users SET email = ?, email_verified_at = NOW() WHERE id = ?')->execute([$row['email'], $row['user_id']]);
            } else {
                $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ? AND email_verified_at IS NULL')->execute([$row['user_id']]);
            }
            $pdo->prepare('UPDATE email_verifications SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$row['user_id']]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        if ($row['purpose'] === 'change') {   // แจ้งอีเมลเดิม (ถ้ามี) เผื่อไม่ได้เป็นคนเปลี่ยนเอง
            Mail::queue($row['old_email'], $row['display_name'], 'email_changed', ['newEmail' => $row['email']]);
        }
        return ['user_id' => (int) $row['user_id'], 'purpose' => $row['purpose']];
    }
}
