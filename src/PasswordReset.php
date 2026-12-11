<?php
declare(strict_types=1);

/**
 * ลืมรหัสผ่าน: token สุ่ม 32 ไบต์ ส่งทางอีเมล เก็บแค่ SHA-256 ในฐานข้อมูล
 * ใช้ได้ครั้งเดียว หมดอายุใน TTL นาที
 */
final class PasswordReset
{
    public const TTL_MINUTES = 60;

    /** ส่งลิงก์ถ้ามีอีเมลนี้ (ไม่บอกว่ามีหรือไม่มี เพื่อกันการเดาอีเมล) */
    public static function request(string $email): void
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id, email, display_name FROM users WHERE email = ?');
        $st->execute([mb_strtolower($email)]);
        $u = $st->fetch();
        if (!$u) return;

        // จำกัด 3 ครั้งต่อชั่วโมงต่อบัญชี กันการใช้ส่งอีเมลรบกวน
        $recent = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
        $recent->execute([$u['id']]);
        if ((int) $recent->fetchColumn() >= 3) return;

        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))')
            ->execute([$u['id'], hash('sha256', $token), self::TTL_MINUTES]);
        Mail::queue($u['email'], $u['display_name'], 'password_reset', [
            'resetUrl' => abs_url('reset-password.php?token=' . $token),
            'minutes'  => self::TTL_MINUTES,
        ]);
    }

    /** คืน user_id ถ้า token ยังใช้ได้ */
    public static function check(string $token): ?int
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        $st = Database::pdo()->prepare('SELECT user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
        $st->execute([hash('sha256', $token)]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** ตั้งรหัสผ่านใหม่ และยกเลิกลิงก์อื่นทั้งหมดของบัญชีนี้ */
    public static function complete(string $token, string $newPassword): ?int
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() FOR UPDATE');
            $st->execute([hash('sha256', $token)]);
            $row = $st->fetch();
            if (!$row) { $pdo->rollBack(); return null; }
            Auth::setPassword((int) $row['user_id'], $newPassword);   // ออกจากระบบทุกอุปกรณ์ + ยกเลิกลิงก์อื่น
            $pdo->commit();
            return (int) $row['user_id'];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }
}
