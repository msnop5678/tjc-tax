<?php
declare(strict_types=1);

/** บันทึกว่าแอดมินคนไหนทำอะไร เมื่อไร จาก IP ไหน (อ่านอย่างเดียว ไม่มีหน้าลบ) */
final class AdminLog
{
    /** ฟิลด์ที่ไม่เก็บลง log */
    private const SKIP = ['_csrf', 'action', 'id', 'back', 'tab', 'next'];

    /** ชื่อคำสั่งที่แสดงในหน้าบันทึก (ที่ไม่มีในนี้จะแสดงชื่อเดิม) */
    public const LABELS = [
        'login'             => 'เข้าสู่ระบบ',
        '2fa_enabled'       => 'เปิดยืนยันตัวตน 2 ขั้น',
        '2fa_disabled'      => 'ปิดยืนยันตัวตน 2 ขั้น',
        '2fa_reset_cli'     => 'รีเซ็ต 2 ขั้นจากเซิร์ฟเวอร์',
        'approve'           => 'อนุมัติสินค้า',
        'reject'            => 'ไม่อนุมัติสินค้า',
        'verify_seller'     => 'สลับสถานะยืนยันผู้ขาย',
        'verify_accountant' => 'สลับสถานะยืนยันนักบัญชี',
        'plan'              => 'เปลี่ยนแพ็กเกจนักบัญชี',
        'order_refund'      => 'บันทึกคืนเงินคำสั่งซื้อ',
        'attempt_refunded'  => 'บันทึกคืนเงินรายการจ่ายซ้ำ',
        'mail_retry'        => 'ส่งอีเมลซ้ำ',
        'mail_process'      => 'สั่งส่งอีเมลในคิว',
        'create_batch'      => 'สร้างรอบโอนเงิน',
        'mark_paid'         => 'บันทึกโอนเงินแล้ว',
        'mark_failed'       => 'บันทึกโอนเงินไม่สำเร็จ',
        'export_bank'       => 'ดาวน์โหลดไฟล์โอนเงิน',
        'export_pnd3'       => 'ดาวน์โหลด ภ.ง.ด.3',
        'export_pnd53'      => 'ดาวน์โหลด ภ.ง.ด.53',
        // admin/messages.php, admin/positions.php
        'done'              => 'ปิดข้อความติดต่อ (จัดการแล้ว)',
        'reopen'            => 'เปิดข้อความติดต่ออีกครั้ง',
        'add'               => 'เพิ่มตำแหน่งงาน',
        'rename'            => 'แก้ชื่อตำแหน่งงาน',
        'up'                => 'เลื่อนตำแหน่งงานขึ้น',
        'down'              => 'เลื่อนตำแหน่งงานลง',
        'delete'            => 'ลบตำแหน่งงาน',
        'team_add'          => 'เพิ่มทีมงาน',
        'team_save'         => 'แก้สิทธิ์ทีมงาน',
        'team_remove'       => 'นำทีมงานออก',
        'user_create'       => 'เพิ่มผู้ใช้',
        'user_password'     => 'ตั้งรหัสผ่านให้ผู้ใช้',
        'user_update'       => 'แก้ไขข้อมูลผู้ใช้',
        'set_side'          => 'เปลี่ยนฝั่งผู้ใช้',
    ];

    public static function record(?int $adminId, string $page, string $action, ?string $target = null, ?string $detail = null): void
    {
        try {
            Database::pdo()->prepare('INSERT INTO admin_audit_log (admin_id, page, action, target_id, detail, ip) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$adminId, mb_substr($page, 0, 80), mb_substr($action, 0, 60), $target === null || $target === '' ? null : mb_substr($target, 0, 40),
                           $detail === null || $detail === '' ? null : mb_substr($detail, 0, 2000), $_SERVER['REMOTE_ADDR'] ?? 'cli']);
        } catch (Throwable $ex) {
            error_log('[audit] ' . $ex->getMessage());   // บันทึกไม่ได้ก็ไม่ควรทำให้งานแอดมินล้ม
        }
    }

    /** หน้าปัจจุบัน เช่น admin/payouts.php */
    public static function page(): string
    {
        $s = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        return preg_match('~/((?:admin|account)/[^/]+|[^/]+)$~', $s, $m) ? $m[1] : $s;
    }

    /** บันทึกคำสั่ง POST ของหน้าแอดมิน: action + id + ฟิลด์อื่น (ยกเว้นรหัสผ่าน/โทเคน) */
    public static function fromRequest(int $adminId): void
    {
        // Team::save/remove/setSide บันทึกเองพร้อมรายละเอียด (เฉพาะที่สำเร็จ)
        if (in_array(self::page(), ['admin/team.php', 'admin/users.php', 'admin/user.php'], true)) return;
        $detail = [];
        foreach ($_POST as $k => $v) {
            if (in_array($k, self::SKIP, true) || stripos((string) $k, 'pass') !== false || !is_string($v)) continue;
            $v = trim($v);
            if ($v !== '') $detail[$k] = mb_substr($v, 0, 300);
        }
        self::record($adminId, self::page(), input('action') ?: 'post', input('id') ?: input('batch'),
            $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null);
    }

    public static function label(string $action): string
    {
        // คำสั่งจัดการสินค้า (ระงับ / ตีกลับ / เปิดขายอีกครั้ง) ใช้ชื่อเดียวกับปุ่มใน Shop::ADMIN_ACTIONS
        return self::LABELS[$action] ?? (Shop::ADMIN_ACTIONS[$action][0] ?? $action);
    }

    /** รายการล่าสุด (กรองตามแอดมิน / คำสั่ง) */
    public static function recent(?int $adminId = null, string $action = '', int $limit = 200): array
    {
        $where = [];
        $args = [];
        if ($adminId) { $where[] = 'l.admin_id = ?'; $args[] = $adminId; }
        if ($action !== '') { $where[] = 'l.action = ?'; $args[] = $action; }
        $st = Database::pdo()->prepare('SELECT l.*, u.display_name, u.email FROM admin_audit_log l LEFT JOIN users u ON u.id = l.admin_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY l.id DESC LIMIT ' . max(1, min($limit, 1000)));
        $st->execute($args);
        return $st->fetchAll();
    }
}
