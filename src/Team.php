<?php
declare(strict_types=1);

/**
 * ทีมงานหลังบ้าน + สิทธิ์ทีละเมนู
 *  - เจ้าของระบบ (users.role = 'admin') มีทุกสิทธิ์เสมอ แก้ไม่ได้
 *  - ทีมงาน = ผู้ใช้คนใดก็ได้ที่มีแถวใน admin_team (ฝั่งเดิมของเขาไม่เปลี่ยน) ใช้ได้เฉพาะเมนูที่ติ๊กไว้
 *  - Auth::user() ดึง perms มาให้แล้วในคีย์ team_perms (null = ไม่ใช่ทีมงาน)
 */
final class Team
{
    /** กลุ่ม => [สิทธิ์ => [ชื่อ, คำอธิบาย]] */
    public const GROUPS = [
        'ผู้ใช้' => [
            'users_view'   => ['ดูผู้ใช้ทั้งหมด', 'รายชื่อผู้ใช้และหน้ารายละเอียดของแต่ละคน'],
            'users_manage' => ['เปลี่ยนฝั่งผู้ใช้', 'สลับลูกค้า ↔ นักบัญชี (ตั้งหรือถอดแอดมินได้เฉพาะเจ้าของระบบ)'],
        ],
        'สินค้า' => [
            'products_review' => ['ตรวจสินค้า', 'อนุมัติหรือไม่อนุมัติสินค้าที่รอตรวจ'],
            'products_manage' => ['จัดการสินค้าทั้งหมด', 'ดูสินค้าทุกชิ้น ระงับ ซ่อน หรือเปิดขายอีกครั้ง'],
        ],
        'ผู้ให้บริการ' => [
            'sellers_verify' => ['ยืนยันผู้ขาย', 'ตรวจบัญชีรับเงินของผู้ขาย'],
            'offices_verify' => ['ยืนยันสำนักงานบัญชี', 'ตรวจใบอนุญาตและเปลี่ยนแพ็กเกจสำนักงาน'],
            'positions'      => ['ตำแหน่งงานบัญชี', 'เพิ่ม แก้ไข และเรียงตำแหน่งงาน'],
        ],
        'การเงิน' => [
            'orders_view'   => ['ดูคำสั่งซื้อ', 'รายการคำสั่งซื้อและยอดขาย'],
            'orders_refund' => ['คืนเงิน', 'บันทึกคืนเงินคำสั่งซื้อและรายการจ่ายซ้ำ'],
            'payouts'       => ['โอนรายได้ผู้ขาย', 'สร้างรอบโอน บันทึกผลโอน และดาวน์โหลดไฟล์ภาษี'],
        ],
        'ระบบ' => [
            'messages' => ['ข้อความติดต่อ', 'อ่านและปิดข้อความจากหน้าติดต่อเรา'],
            'emails'   => ['อีเมลของระบบ', 'ดูคิวอีเมลและสั่งส่งซ้ำ'],
            'audit'    => ['บันทึกการกระทำ', 'ดูว่าใครทำอะไรในหลังบ้าน'],
            'team'     => ['จัดการทีมงาน', 'เพิ่ม/นำออกทีมงาน และให้สิทธิ์ได้ไม่เกินสิทธิ์ของตัวเอง'],
        ],
    ];

    /** บทบาทสำเร็จรูป (custom = ติ๊กเอง) */
    public const ROLES = [
        'reviewer' => ['ผู้ตรวจสินค้า', ['users_view', 'products_review', 'products_manage', 'sellers_verify', 'offices_verify']],
        'finance'  => ['การเงิน', ['users_view', 'orders_view', 'orders_refund', 'payouts']],
        'support'  => ['ซัพพอร์ต', ['users_view', 'orders_view', 'messages', 'emails']],
        'custom'   => ['กำหนดเอง', []],
    ];

    public static function all(): array
    {
        return array_merge(...array_values(array_map('array_keys', self::GROUPS)));
    }

    public static function label(string $perm): string
    {
        foreach (self::GROUPS as $g) if (isset($g[$perm])) return $g[$perm][0];
        return $perm;
    }

    public static function isOwner(array $user): bool
    {
        return ($user['role'] ?? '') === 'admin';
    }

    /** เข้าหลังบ้านได้ไหม (เจ้าของระบบ หรือทีมงาน) */
    public static function isStaff(array $user): bool
    {
        return self::isOwner($user) || self::permsOf($user) !== null;
    }

    /** null = ไม่ใช่ทีมงาน */
    public static function permsOf(array $user): ?array
    {
        if (self::isOwner($user)) return self::all();
        if (!array_key_exists('team_perms', $user)) {
            $st = Database::pdo()->prepare('SELECT perms FROM admin_team WHERE user_id = ?');
            $st->execute([(int) ($user['id'] ?? 0)]);
            $p = $st->fetchColumn();
            $user['team_perms'] = $p === false ? null : $p;
        }
        return $user['team_perms'] === null ? null : self::clean(explode(',', (string) $user['team_perms']));
    }

    public static function can(array $user, string ...$anyOf): bool
    {
        $p = self::permsOf($user) ?? [];
        foreach ($anyOf as $perm) if (in_array($perm, $p, true)) return true;
        return false;
    }

    /** เฉพาะสิทธิ์ที่มีจริง เรียงตามลำดับในเมนู; คืนเงินต้องดูคำสั่งซื้อได้ด้วย */
    public static function clean(array $perms): array
    {
        $perms = array_map('trim', $perms);
        if (in_array('orders_refund', $perms, true)) $perms[] = 'orders_view';
        return array_values(array_filter(self::all(), fn($k) => in_array($k, $perms, true)));
    }

    /** บทบาทที่ตรงกับชุดสิทธิ์ (ไม่ตรง = custom) */
    public static function roleFor(array $perms): string
    {
        $perms = self::clean($perms);
        foreach (self::ROLES as $k => [, $set]) {
            if ($k !== 'custom' && self::clean($set) === $perms) return $k;
        }
        return 'custom';
    }

    /** เจ้าของระบบ + ทีมงาน ทั้งหมด */
    public static function members(): array
    {
        $rows = Database::pdo()->query(
            "SELECT u.id, u.email, u.display_name, u.role, u.totp_enabled_at, t.role_key, t.perms, t.created_at team_since, a.display_name added_by_name,
                    (SELECT MAX(l.created_at) FROM admin_audit_log l WHERE l.admin_id = u.id) last_active
             FROM users u LEFT JOIN admin_team t ON t.user_id = u.id LEFT JOIN users a ON a.id = t.added_by
             WHERE u.deleted_at IS NULL AND (u.role = 'admin' OR t.user_id IS NOT NULL)
             ORDER BY u.role = 'admin' DESC, t.created_at, u.id")->fetchAll();
        foreach ($rows as &$r) {
            $r['owner'] = $r['role'] === 'admin';
            $r['perm_list'] = $r['owner'] ? self::all() : self::clean(explode(',', (string) $r['perms']));
        }
        return $rows;
    }

    /** ผู้ใช้ที่เพิ่มเป็นทีมงานได้ (ค้นจากชื่อหรืออีเมล) */
    public static function candidates(string $q, int $limit = 8): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) return [];
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_strtolower($q)) . '%';
        $st = Database::pdo()->prepare(
            "SELECT u.id, u.email, u.display_name, u.role FROM users u
             WHERE u.deleted_at IS NULL AND u.role <> 'admin' AND NOT EXISTS (SELECT 1 FROM admin_team t WHERE t.user_id = u.id)
               AND (LOWER(u.email) LIKE ? OR LOWER(u.display_name) LIKE ? OR u.id = ?)
             ORDER BY u.id DESC LIMIT " . (int) $limit);
        $st->execute([$like, $like, ctype_digit($q) ? (int) $q : 0]);
        return $st->fetchAll();
    }

    /** สิทธิ์ที่ $actor ให้คนอื่นได้ (ไม่เกินของตัวเอง) */
    public static function grantable(array $actor): array
    {
        return self::permsOf($actor) ?? [];
    }

    /**
     * เพิ่ม/แก้สิทธิ์ทีมงาน — คืนข้อความผิดพลาด หรือ null ถ้าสำเร็จ
     * ส่งอีเมลแจ้งเจ้าตัว และบันทึก admin_audit_log ไว้ด้วย
     */
    public static function save(array $actor, int $userId, array $perms, bool $isNew): ?string
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT u.id, u.email, u.display_name, u.role, t.perms FROM users u LEFT JOIN admin_team t ON t.user_id = u.id WHERE u.id = ? AND u.deleted_at IS NULL');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u) return 'ไม่พบผู้ใช้นี้';
        if ($u['role'] === 'admin') return 'เจ้าของระบบมีทุกสิทธิ์อยู่แล้ว แก้ไขไม่ได้';
        if ($userId === (int) $actor['id']) return 'แก้สิทธิ์ของตัวเองไม่ได้ ให้เจ้าของระบบหรือทีมงานคนอื่นแก้ให้';
        if ($isNew && $u['perms'] !== null) return 'ผู้ใช้นี้อยู่ในทีมงานแล้ว';
        if (!$isNew && $u['perms'] === null) return 'ผู้ใช้นี้ไม่ได้อยู่ในทีมงาน';
        if (!Auth::hasEmail($u['email'])) return 'ทีมงานต้องมีอีเมลจริง (ใช้รับรหัสยืนยันตัวตนตอนเข้าสู่ระบบ) — ให้เจ้าตัวเพิ่มอีเมลในหน้าบัญชีก่อน';

        $perms = self::clean($perms);
        if (!$perms) return 'กรุณาเลือกสิทธิ์อย่างน้อย 1 เมนู';
        $mine = self::grantable($actor);
        $old = $u['perms'] === null ? [] : self::clean(explode(',', $u['perms']));
        // ให้/ถอนได้เฉพาะสิทธิ์ที่ตัวเองมี — สิทธิ์อื่นของเขาคงเดิม
        $over = array_diff(array_merge(array_diff($perms, $old), array_diff($old, $perms)), $mine);
        if ($over) return 'คุณให้หรือถอนสิทธิ์ที่ตัวเองไม่มีไม่ได้: ' . implode(', ', array_map([self::class, 'label'], $over));
        if (!$isNew && $old === $perms) return null;

        $csv = implode(',', $perms);
        $pdo->prepare('INSERT INTO admin_team (user_id, role_key, perms, added_by) VALUES (?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE role_key = VALUES(role_key), perms = VALUES(perms)')
            ->execute([$userId, self::roleFor($perms), $csv, (int) $actor['id']]);
        $added = array_diff($perms, $old);
        $removed = array_diff($old, $perms);
        AdminLog::record((int) $actor['id'], 'admin/team.php', $isNew ? 'team_add' : 'team_save', (string) $userId,
            $u['display_name'] . ': ' . ($added ? '+' . implode(' +', $added) : '') . ($removed ? ' -' . implode(' -', $removed) : ''));
        self::notify($u, $actor, $isNew ? 'added' : 'changed', $perms);
        return null;
    }

    public static function remove(array $actor, int $userId): ?string
    {
        $st = Database::pdo()->prepare('SELECT u.id, u.email, u.display_name, u.role, t.perms FROM users u JOIN admin_team t ON t.user_id = u.id WHERE u.id = ?');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u) return 'ผู้ใช้นี้ไม่ได้อยู่ในทีมงาน';
        if ($userId === (int) $actor['id']) return 'นำตัวเองออกจากทีมงานไม่ได้';
        $over = array_diff(self::clean(explode(',', $u['perms'])), self::grantable($actor));
        if ($over) return 'ทีมงานคนนี้มีสิทธิ์ที่คุณไม่มี (' . implode(', ', array_map([self::class, 'label'], $over)) . ') — ให้เจ้าของระบบนำออก';
        Database::pdo()->prepare('DELETE FROM admin_team WHERE user_id = ?')->execute([$userId]);
        AdminLog::record((int) $actor['id'], 'admin/team.php', 'team_remove', (string) $userId, $u['display_name']);
        self::notify($u, $actor, 'removed', []);
        return null;
    }

    /** ฝั่งที่ตั้งได้จากหลังบ้าน => ค่า users.role */
    public const SIDE_ROLES = ['customer' => 'buyer', 'accountant' => 'accountant', 'admin' => 'admin'];

    /**
     * เปลี่ยนฝั่งของผู้ใช้ (ลูกค้า / นักบัญชี / แอดมิน) — คืนข้อความผิดพลาด หรือ null ถ้าสำเร็จ
     *  - ต้องมีสิทธิ์ users_manage / ตั้งหรือถอดแอดมิน = เจ้าของระบบเท่านั้น
     *  - เปลี่ยนของตัวเองไม่ได้ / ต้องเหลือแอดมินอย่างน้อย 1 คน / แอดมินต้องมีอีเมลจริง (รับรหัส 2 ขั้น)
     */
    public static function setSide(array $actor, int $userId, string $side, ?int &$suspended = null): ?string
    {
        $suspended = 0;
        if (!isset(self::SIDE_ROLES[$side])) return 'ฝั่งไม่ถูกต้อง';
        if (!self::can($actor, 'users_manage')) return 'คุณไม่มีสิทธิ์เปลี่ยนฝั่งผู้ใช้';
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id, email, display_name, role FROM users WHERE id = ? AND deleted_at IS NULL');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u) return 'ไม่พบผู้ใช้นี้';
        if ($userId === (int) $actor['id']) return 'เปลี่ยนฝั่งของตัวเองไม่ได้';
        $from = Auth::side($u);
        if ($from === $side) return null;
        if (($from === 'admin' || $side === 'admin') && !self::isOwner($actor)) return 'ตั้งหรือถอดแอดมินได้เฉพาะเจ้าของระบบ';
        if ($side === 'admin' && !Auth::hasEmail($u['email'])) return 'แอดมินต้องมีอีเมลจริง (ใช้รับรหัสยืนยันตอนเข้าสู่ระบบ) — ให้เจ้าตัวเพิ่มอีเมลก่อน';
        if ($from === 'admin' && (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND deleted_at IS NULL")->fetchColumn() <= 1) {
            return 'ต้องมีแอดมินอย่างน้อย 1 คน';
        }
        $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([self::SIDE_ROLES[$side], $userId]);
        if ($side === 'admin') $pdo->prepare('DELETE FROM admin_team WHERE user_id = ?')->execute([$userId]);   // แอดมินมีทุกสิทธิ์อยู่แล้ว
        // เปลี่ยนเป็นลูกค้า → ระงับสินค้าที่วางขาย/ซ่อน/รอตรวจ ทั้งหมด (ผู้ขายเปิดเองไม่ได้ ผู้ดูแลกด "เปิดขายอีกครั้ง" ได้ที่หน้าสินค้า)
        if ($side === 'customer') {
            $reason = 'บัญชีผู้ขายถูกเปลี่ยนเป็นฝั่งลูกค้า';
            $ids = $pdo->prepare("SELECT id FROM products WHERE seller_id = ? AND status IN ('approved', 'hidden', 'pending')");
            $ids->execute([$userId]);
            foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $pid) {
                if (Shop::adminModerate((int) $pid, (int) $actor['id'], 'suspend', $reason) === null) $suspended++;
            }
        }
        AdminLog::record((int) $actor['id'], 'admin/users.php', 'set_side', (string) $userId,
            $u['display_name'] . ': ' . Auth::SIDES[$from]['label'] . ' → ' . Auth::SIDES[$side]['label'] . ($suspended ? " (ระงับสินค้า $suspended รายการ)" : ''));
        if (Auth::hasEmail($u['email'])) {
            Mail::queue($u['email'], $u['display_name'], 'side_changed', [
                'from' => Auth::SIDES[$from]['label'], 'to' => Auth::SIDES[$side]['label'], 'side' => $side, 'suspended' => $suspended,
                'by' => $actor['display_name'], 'changedAt' => thai_date(date('Y-m-d')) . ' ' . date('H:i') . ' น.',
            ]);
        }
        return null;
    }

    /** รหัสผ่านสุ่มที่อ่านง่าย (ไม่มี 0/O/1/l) สำหรับบัญชีที่แอดมินสร้าง/ตั้งให้ */
    public static function randomPassword(int $len = 10): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $s = '';
        for ($i = 0; $i < $len; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
        return $s;
    }

    /**
     * แอดมินสร้างผู้ใช้ (เช่นบัญชีทดสอบ) — $login เป็นอีเมลหรือชื่อผู้ใช้ก็ได้ ไม่บังคับอีเมล
     * คืน [error|null, id]; รหัสผ่านว่าง = สุ่มให้ (ค่าที่ใช้จริงคืนกลับทาง $password)
     */
    public static function createUser(array $actor, string $name, string $login, string &$password, string $side): array
    {
        if (!self::can($actor, 'users_manage')) return ['คุณไม่มีสิทธิ์เพิ่มผู้ใช้', 0];
        if (!isset(self::SIDE_ROLES[$side])) return ['ฝั่งไม่ถูกต้อง', 0];
        $login = mb_strtolower(trim($login));
        if (str_contains($login, '@')) {
            if (!filter_var($login, FILTER_VALIDATE_EMAIL) || strlen($login) > 191 || !Auth::hasEmail($login)) return ['อีเมลไม่ถูกต้อง', 0];
        } elseif (!preg_match('/^[a-z0-9][a-z0-9._-]{2,29}$/', $login)) {
            return ['ชื่อผู้ใช้ 3–30 ตัว ใช้ a-z 0-9 . _ - (ขึ้นต้นด้วยตัวอักษรหรือตัวเลข) หรือกรอกเป็นอีเมล', 0];
        }
        $email = Auth::loginToEmail($login);
        if (Auth::emailExists($email)) return ['ชื่อผู้ใช้/อีเมลนี้มีคนใช้แล้ว', 0];
        if ($side === 'admin' && !self::isOwner($actor)) return ['สร้างแอดมินได้เฉพาะเจ้าของระบบ', 0];
        if ($side === 'admin' && !Auth::hasEmail($email)) return ['แอดมินต้องมีอีเมลจริง (ใช้รับรหัสยืนยันตอนเข้าสู่ระบบ)', 0];
        $password = trim($password) === '' ? self::randomPassword() : $password;
        if (strlen($password) < 8) return ['รหัสผ่านอย่างน้อย 8 ตัวอักษร (เว้นว่างเพื่อสุ่มให้)', 0];
        $name = trim($name) !== '' ? str_limit(trim($name), 150) : Auth::loginName($email);
        // แอดมินสร้างเอง = ถือว่ายืนยันอีเมลแล้ว (ใช้ทดสอบได้ทันที ไม่ต้องรอลิงก์)
        $id = Auth::registerHashed($email, password_hash($password, PASSWORD_DEFAULT), $name, self::SIDE_ROLES[$side], Auth::hasEmail($email));
        self::keepAdminPassword($id, $password);
        AdminLog::record((int) $actor['id'], 'admin/users.php', 'user_create', (string) $id, $name . ' (' . Auth::loginName($email) . ') ฝั่ง' . Auth::SIDES[$side]['label']);
        return [null, $id];
    }

    /** เก็บรหัสที่แอดมินตั้งให้แบบเข้ารหัสถอดกลับได้ (เปิดดูได้ที่หน้าผู้ใช้ จนกว่าผู้ใช้จะเปลี่ยนรหัสเอง) */
    private static function keepAdminPassword(int $userId, string $password): void
    {
        Database::pdo()->prepare('UPDATE users SET admin_pw = ? WHERE id = ?')->execute([Secret::encrypt($password), $userId]);
    }

    /** รหัสที่แอดมินตั้งให้ล่าสุด (null = ผู้ใช้ตั้งเอง/เปลี่ยนเองแล้ว ดูไม่ได้) — ต้องมีสิทธิ์จัดการผู้ใช้ */
    public static function viewAdminPassword(array $actor, array $u): ?string
    {
        if (!self::can($actor, 'users_manage')) return null;
        if ((self::isOwner($u) || self::isStaff($u)) && !self::isOwner($actor)) return null;
        return Secret::decrypt($u['admin_pw'] ?? null);
    }

    /** แอดมินตั้งรหัสผ่านใหม่ให้ผู้ใช้ (รหัสที่ผู้ใช้ตั้งเองดูไม่ได้เพราะเก็บแบบเข้ารหัสทางเดียว) — รหัสว่าง = สุ่มให้ */
    public static function resetPassword(array $actor, int $userId, string &$password): ?string
    {
        if (!self::can($actor, 'users_manage')) return 'คุณไม่มีสิทธิ์ตั้งรหัสผ่านให้ผู้ใช้';
        $st = Database::pdo()->prepare('SELECT id, email, display_name, role FROM users WHERE id = ? AND deleted_at IS NULL');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u) return 'ไม่พบผู้ใช้นี้';
        if ($userId === (int) $actor['id']) return 'เปลี่ยนรหัสผ่านของตัวเองที่หน้า "ความปลอดภัย"';
        if ((self::isOwner($u) || self::isStaff($u)) && !self::isOwner($actor)) return 'ตั้งรหัสผ่านให้แอดมิน/ทีมงานได้เฉพาะเจ้าของระบบ';
        $password = trim($password) === '' ? self::randomPassword() : $password;
        if (strlen($password) < 8) return 'รหัสผ่านอย่างน้อย 8 ตัวอักษร (เว้นว่างเพื่อสุ่มให้)';
        Auth::setPassword($userId, $password);
        self::keepAdminPassword($userId, $password);
        AdminLog::record((int) $actor['id'], 'admin/user.php', 'user_password', (string) $userId, $u['display_name'] . ' (' . Auth::loginName($u['email']) . ')');
        return null;
    }

    /** แก้ไขข้อมูลบัญชีโดยผู้ดูแล โดยไม่แตะรหัสผ่านหรือสิทธิ์ของผู้ใช้ */
    public static function updateUser(array $actor, int $userId, string $name, string $login, string $phone): ?string
    {
        if (!self::can($actor, 'users_manage')) return 'คุณไม่มีสิทธิ์แก้ไขข้อมูลผู้ใช้';
        $st = Database::pdo()->prepare('SELECT id, email, display_name, role FROM users WHERE id = ? AND deleted_at IS NULL');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u) return 'ไม่พบผู้ใช้นี้';
        if ((self::isOwner($u) || self::isStaff($u)) && !self::isOwner($actor)) return 'แก้ไขข้อมูลแอดมิน/ทีมงานได้เฉพาะเจ้าของระบบ';

        $name = str_limit(trim($name), 150);
        if ($name === '') return 'กรุณาระบุชื่อที่แสดง';
        $login = mb_strtolower(trim($login));
        if (str_contains($login, '@')) {
            if (!filter_var($login, FILTER_VALIDATE_EMAIL) || strlen($login) > 191 || !Auth::hasEmail($login)) return 'อีเมลไม่ถูกต้อง';
        } elseif (!preg_match('/^[a-z0-9][a-z0-9._-]{2,29}$/', $login)) {
            return 'ชื่อเข้าสู่ระบบต้องมี 3–30 ตัว และใช้ได้เฉพาะ a-z, 0-9, จุด, _ หรือ -';
        }
        $email = Auth::loginToEmail($login);
        $exists = Database::pdo()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $exists->execute([$email, $userId]);
        if ($exists->fetchColumn()) return 'ชื่อเข้าสู่ระบบ/อีเมลนี้มีผู้ใช้งานแล้ว';
        $phone = str_limit(trim($phone), 30);
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{9,20}$/', $phone)) return 'รูปแบบเบอร์โทรไม่ถูกต้อง';

        $emailChanged = $email !== $u['email'];
        Database::pdo()->prepare('UPDATE users SET display_name = ?, email = ?, phone = ?, email_verified_at = CASE WHEN ? THEN NULL ELSE email_verified_at END WHERE id = ?')
            ->execute([$name, $email, $phone ?: null, $emailChanged ? 1 : 0, $userId]);
        AdminLog::record((int) $actor['id'], 'admin/user.php', 'user_update', (string) $userId, $name . ' (' . Auth::loginName($email) . ')');
        return null;
    }

    private static function notify(array $u, array $actor, string $kind, array $perms): void
    {
        Mail::queue($u['email'], $u['display_name'], 'team_changed', [
            'kind' => $kind, 'perms' => array_map([self::class, 'label'], $perms),
            'by' => $actor['display_name'], 'changedAt' => thai_date(date('Y-m-d')) . ' ' . date('H:i') . ' น.',
        ]);
    }
}
