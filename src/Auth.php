<?php
declare(strict_types=1);

final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = $_SESSION['user_id'] ?? null;
            if ($id) {
                $st = Database::pdo()->prepare('SELECT id, email, display_name, phone, phone_login, role, avatar_url, created_at, email_verified_at, password_changed_at, totp_enabled_at, (SELECT perms FROM admin_team t WHERE t.user_id = users.id) team_perms FROM users WHERE id = ? AND deleted_at IS NULL');
                $st->execute([$id]);
                $u = $st->fetch() ?: null;
                // เปลี่ยนรหัสผ่านหลังจาก session นี้เข้าสู่ระบบ → ออกจากระบบ (อุปกรณ์อื่นที่ยังค้างอยู่)
                if ($u && $u['password_changed_at'] && strtotime($u['password_changed_at']) > (int) ($_SESSION['auth_at'] ?? 0)) {
                    $u = null;
                }
                // ต้องใช้ 2 ขั้น (เปิดเอง หรือแอดมินที่ถูกบังคับ) แต่ session นี้ไม่ได้กรอกรหัสจากอีเมล → ออกจากระบบ
                if ($u && TwoFactor::activeFor($u) && empty($_SESSION['mfa'])) {
                    $u = null;
                }
                if ($u) {
                    unset($u['password_changed_at']);
                    self::$user = $u;
                } else {
                    unset($_SESSION['user_id'], $_SESSION['auth_at']);
                }
            }
        }
        return self::$user;
    }

    /**
     * 3 ฝั่งของเว็บ (แสดงกำกับชื่อทุกหน้า)
     *  - ลูกค้า: มาหานักบัญชี ซื้อไฟล์ คำนวณภาษี
     *  - นักบัญชี: ลงโปรไฟล์สำนักงานเพื่อหาลูกค้า และลงขายไฟล์ได้
     *  - แอดมิน: เจ้าของเว็บ ดูแลระบบ และลงขายไฟล์ของเราเอง
     */
    public const SIDES = [
        'customer'   => ['label' => 'ลูกค้า', 'desc' => 'ลูกค้า — หานักบัญชี ซื้อไฟล์บัญชี และคำนวณภาษี'],
        'accountant' => ['label' => 'นักบัญชี', 'desc' => 'นักบัญชี — ยืนยันตัวตนแล้ว ลงโปรไฟล์หางาน / หาลูกค้า และลงขายไฟล์บัญชีได้'],
        'admin'      => ['label' => 'แอดมิน', 'desc' => 'แอดมิน (เจ้าของเว็บไซต์) — ดูแลระบบ ตรวจสินค้า และขายไฟล์ของเว็บ'],
    ];

    /** role ในฐานข้อมูล → ฝั่ง (role 'seller' แบบเก่าที่ไม่มีโปรไฟล์นักบัญชี นับเป็นลูกค้า) */
    public static function side(array $user): string
    {
        return match ($user['role'] ?? 'buyer') {
            'admin' => 'admin',
            'accountant' => 'accountant',
            default => 'customer',
        };
    }

    /** ลงขายไฟล์ได้เฉพาะแอดมิน (เว็บขายเอง) และนักบัญชีที่ลงโปรไฟล์แล้ว */
    public static function canSell(array $user): bool
    {
        // แอดมิน = เว็บขายเอง / คนอื่นต้องกรอกข้อมูลยืนยันตัวตน (ผู้ให้บริการ) ก่อน
        $side = self::side($user);
        if ($side === 'admin') return true;
        return $side === 'accountant' && Providers::exists((int) $user['id']);
    }

    public static function sideLabel(array $user): string
    {
        return self::SIDES[self::side($user)]['label'];
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    /** $mfa: true = เพิ่งผ่านรหัส 6 หลัก, false = ยังไม่ผ่าน, null = คงค่าเดิมของ session (login ซ้ำในเซสชันเดิม) */
    public static function login(int $userId, ?bool $mfa = null): void
    {
        $mfa ??= !empty($_SESSION['mfa']) && (int) ($_SESSION['user_id'] ?? 0) === $userId;
        session_regenerate_id(true);
        unset($_SESSION['2fa_pending']);
        $_SESSION['user_id'] = $userId;
        $_SESSION['auth_at'] = time();
        $_SESSION['mfa'] = $mfa;
        self::$loaded = false;
    }

    /** แอดมินเข้าสู่ระบบ → บันทึกลง admin_audit_log (เรียกหลัง login สำเร็จ) */
    public static function logAdminLogin(): void
    {
        $u = self::user();
        if ($u && Team::isStaff($u)) {
            $how = empty($_SESSION['mfa']) ? 'รหัสผ่าน' : (!empty($_SESSION['mfa_trusted']) ? 'รหัสผ่าน + เครื่องที่จดจำไว้' : 'รหัสผ่าน + รหัส 6 หลัก');
            AdminLog::record((int) $u['id'], 'login.php', 'login', null, $how);
        }
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
        self::$loaded = true;
    }

    /** คืน user id ถ้าอีเมลและรหัสผ่านถูก */
    /** สมัครด้วยชื่อผู้ใช้ (ไม่มีอีเมล) → เก็บในช่องอีเมลเป็น ชื่อผู้ใช้@noemail.invalid (โดเมน .invalid ส่งเมลไม่ได้แน่นอน) */
    public const NO_EMAIL_DOMAIN = 'noemail.invalid';

    /** ช่องเข้าสู่ระบบรับได้ทั้งอีเมลและชื่อผู้ใช้ */
    public static function loginToEmail(string $login): string
    {
        $login = mb_strtolower(trim($login));
        return str_contains($login, '@') ? $login : $login . '@' . self::NO_EMAIL_DOMAIN;
    }

    public static function hasEmail(string $email): bool
    {
        return !str_ends_with(mb_strtolower($email), '@' . self::NO_EMAIL_DOMAIN);
    }

    /** ชื่อที่ใช้เข้าสู่ระบบ: อีเมลจริง หรือชื่อผู้ใช้ */
    public static function loginName(string $email): string
    {
        return self::hasEmail($email) ? $email : substr($email, 0, -strlen('@' . self::NO_EMAIL_DOMAIN));
    }

    /**
     * เบอร์โทรแบบมาตรฐานสำหรับเข้าสู่ระบบ: ตัดช่องว่าง/ขีด/วงเล็บ, +66 / 66 → 0
     * ไทย: 0 + 8–9 หลัก (บ้าน/มือถือ) · ต่างประเทศ: + ตามด้วย 9–15 หลัก · ไม่ถูกรูปแบบ → null
     */
    public static function normalizePhone(string $phone): ?string
    {
        $p = preg_replace('/[\s\-().]/u', '', trim($phone)) ?? '';
        if (preg_match('/^\+?66(\d{8,9})$/', $p, $m)) $p = '0' . $m[1];
        if (preg_match('/^0\d{8,9}$/', $p) || preg_match('/^\+[1-9]\d{8,14}$/', $p)) return $p;
        return null;
    }

    /** ช่องเข้าสู่ระบบเป็นเบอร์โทร (ไม่มี @ และเป็นตัวเลขล้วนหลังตัดช่องว่าง/ขีด) */
    public static function isPhoneLogin(string $login): bool
    {
        return !str_contains($login, '@') && (bool) preg_match('/^\+?[\d\s\-().]{9,20}$/', trim($login));
    }

    /**
     * ช่องเข้าสู่ระบบ (อีเมล / ชื่อผู้ใช้ / เบอร์โทร) → อีเมลในตาราง users
     */
    public static function emailForLogin(string $login): string
    {
        if (self::isPhoneLogin($login)) {
            $norm = self::normalizePhone($login) ?? preg_replace('/\D/', '', $login);
            $st = Database::pdo()->prepare('SELECT email FROM users WHERE phone_login = ? AND deleted_at IS NULL');
            $st->execute([$norm]);
            if ($found = $st->fetchColumn()) return (string) $found;   // ไม่พบเบอร์ → ลองเป็นชื่อผู้ใช้ที่เป็นตัวเลข
        }
        return self::loginToEmail($login);
    }

    /** เบอร์นี้ผูกเข้าสู่ระบบกับบัญชีอื่นแล้วหรือยัง */
    public static function phoneTaken(string $norm, int $exceptUserId = 0): bool
    {
        $st = Database::pdo()->prepare('SELECT 1 FROM users WHERE phone_login = ? AND id <> ?');
        $st->execute([$norm, $exceptUserId]);
        return (bool) $st->fetchColumn();
    }

    public static function attempt(string $email, string $password): ?int
    {
        $st = Database::pdo()->prepare('SELECT id, password_hash FROM users WHERE email = ? AND deleted_at IS NULL');
        $st->execute([self::emailForLogin($email)]);
        $row = $st->fetch();
        // ตรวจรหัสผ่านทุกครั้งแม้ไม่พบอีเมล เพื่อไม่ให้เดาได้จากเวลาตอบกลับ
        $hash = $row['password_hash'] ?? password_hash('dummy-password', PASSWORD_DEFAULT);
        if (!password_verify($password, $hash) || !$row) {
            return null;
        }
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            Database::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
        }
        return (int) $row['id'];
    }

    /** เพดานการล็อกอินผิด: ต่อชื่อบัญชี / ต่อ IP ภายในช่วงเวลา (วินาที) */
    public const THROTTLE_PER_LOGIN = 5;
    public const THROTTLE_PER_IP    = 20;
    public const THROTTLE_WINDOW    = 900;

    /** จำนวนนาทีที่ต้องรอ ถ้าถูกล็อก; null = ล็อกอินได้ */
    public static function loginLockedMinutes(string $login, string $ip): ?int
    {
        $st = Database::pdo()->prepare(
            'SELECT
               (SELECT COUNT(*) FROM login_attempts WHERE login = :l AND created_at > NOW() - INTERVAL :w1 SECOND) AS by_login,
               (SELECT COUNT(*) FROM login_attempts WHERE ip = :ip AND created_at > NOW() - INTERVAL :w2 SECOND) AS by_ip');
        $st->execute([':l' => self::loginToEmail($login), ':ip' => $ip, ':w1' => self::THROTTLE_WINDOW, ':w2' => self::THROTTLE_WINDOW]);
        $c = $st->fetch();
        if ($c['by_login'] < self::THROTTLE_PER_LOGIN && $c['by_ip'] < self::THROTTLE_PER_IP) return null;
        return (int) ceil(self::THROTTLE_WINDOW / 60);
    }

    public static function recordLoginFailure(string $login, string $ip): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('INSERT INTO login_attempts (ip, login) VALUES (?, ?)')
            ->execute([$ip, mb_substr(self::loginToEmail($login), 0, 191)]);
        if (random_int(1, 50) === 1) {   // เก็บกวาดแถวเก่าเป็นครั้งคราว
            $pdo->exec('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
        }
    }

    public static function clearLoginFailures(string $login): void
    {
        Database::pdo()->prepare('DELETE FROM login_attempts WHERE login = ?')->execute([self::loginToEmail($login)]);
    }

    /** ตรวจรหัสผ่านของผู้ใช้ที่ล็อกอินอยู่ (ใช้ก่อนเปลี่ยนรหัสผ่าน) */
    public static function verifyPassword(int $userId, string $password): bool
    {
        $st = Database::pdo()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$userId]);
        $hash = $st->fetchColumn();
        return $hash !== false && password_verify($password, (string) $hash);
    }

    /**
     * ตั้งรหัสผ่านใหม่: session อื่นทั้งหมดของบัญชีนี้จะถูกออกจากระบบ และลิงก์รีเซ็ตที่ค้างอยู่ใช้ไม่ได้
     * ผู้เรียกต้อง Auth::login() ใหม่ถ้าต้องการให้ session ปัจจุบันอยู่ต่อ
     */
    public static function setPassword(int $userId, string $newPassword): void
    {
        $pdo = Database::pdo();
        // เวลาจากฝั่ง PHP (ใช้เทียบกับ $_SESSION['auth_at'] ซึ่งเป็นเวลา PHP เหมือนกัน)
        // admin_pw = NULL: รหัสที่ผู้ใช้ตั้งเองแอดมินดูไม่ได้ (Team::resetPassword จะเก็บใหม่หลังเรียกเมธอดนี้)
        $pdo->prepare('UPDATE users SET password_hash = ?, admin_pw = NULL, password_changed_at = ? WHERE id = ?')
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), date('Y-m-d H:i:s'), $userId]);
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$userId]);
        TwoFactor::forgetAll($userId);   // เครื่องที่จดจำไว้ต้องกรอกรหัส 2 ขั้นใหม่ทุกเครื่อง
    }

    public static function register(string $email, string $password, string $name, string $role): int
    {
        return self::registerHashed($email, password_hash($password, PASSWORD_DEFAULT), $name, $role);
    }

    /** สร้างบัญชีจาก hash ที่เตรียมไว้ (สมัครผ่าน OTP: เก็บแค่ hash ระหว่างรอรหัส) — $verified = ยืนยันอีเมลแล้ว */
    public static function registerHashed(string $email, string $hash, string $name, string $role, bool $verified = false): int
    {
        $st = Database::pdo()->prepare('INSERT INTO users (email, password_hash, display_name, role, email_verified_at) VALUES (?, ?, ?, ?, ' . ($verified ? 'NOW()' : 'NULL') . ')');
        $st->execute([mb_strtolower($email), $hash, $name, $role]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function emailExists(string $email): bool
    {
        $st = Database::pdo()->prepare('SELECT 1 FROM users WHERE email = ?');
        $st->execute([mb_strtolower($email)]);
        return (bool) $st->fetchColumn();
    }

    public static function requireLogin(): array
    {
        $u = self::user();
        if (!$u) {
            flash('info', 'กรุณาเข้าสู่ระบบก่อน');
            redirect(url('login.php') . '?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? ''));
        }
        return $u;
    }

    /**
     * ทุกหน้าแอดมิน: ต้องเป็นเจ้าของระบบหรือทีมงาน และทุกคำสั่ง POST ถูกบันทึกลง admin_audit_log
     * $anyOf = สิทธิ์ที่ต้องมีอย่างน้อย 1 อย่าง (ไม่ระบุ = ทีมงานทุกคนเข้าได้)
     * (ถูกบังคับ 2 ขั้น: user() ออกจากระบบให้เองถ้า session นี้ไม่ได้กรอกรหัสจากอีเมล)
     */
    public static function requireAdmin(string ...$anyOf): array
    {
        $u = self::requireLogin();
        if (!Team::isStaff($u)) not_found();
        if ($anyOf) self::requirePerm($u, ...$anyOf);
        if (is_post()) {
            verify_csrf();
            AdminLog::fromRequest((int) $u['id']);
        }
        return $u;
    }

    /** ไม่มีสิทธิ์เมนูนี้ → กลับหน้าภาพรวมหลังบ้านพร้อมแจ้งเตือน (ไม่บันทึกคำสั่ง) */
    public static function requirePerm(array $u, string ...$anyOf): void
    {
        if (Team::can($u, ...$anyOf)) return;
        $msg = 'คุณไม่มีสิทธิ์ใช้เมนูนี้ (' . implode(' / ', array_map([Team::class, 'label'], $anyOf)) . ') — ติดต่อเจ้าของระบบเพื่อขอสิทธิ์';
        if (wants_json()) json_reply(['ok' => false, 'message' => $msg], 403);
        flash('error', $msg);
        redirect(url('admin/'));
    }
}
