<?php
declare(strict_types=1);

/**
 * สิทธิของเจ้าของข้อมูล (PDPA): ดาวน์โหลดข้อมูลของตัวเอง และลบบัญชี
 *
 * ลบบัญชี = ทำให้ระบุตัวตนไม่ได้ (ไม่ลบแถว users) เพราะคำสั่งซื้อ การโอนเงิน และเอกสารภาษีต้องเก็บตามกฎหมาย
 *  - ลบทิ้ง: ข้อมูลยืนยันตัวตน, บัญชีรับเงิน, โปรไฟล์ในทำเนียบ (+ คำขอติดต่อ/รีวิวที่ได้รับ), แผนภาษี, token ต่างๆ
 *  - ซ่อน: สินค้าที่ลงขาย (ผู้ที่ซื้อไปแล้วยังดาวน์โหลดได้)
 *  - เก็บไว้: คำสั่งซื้อ (ชื่อ/เลขผู้เสียภาษีในใบกำกับ), รายการโอนเงิน + 50 ทวิ (มีสำเนาชื่อ/เลขภาษี/บัญชีในตัว),
 *             รีวิวที่เขียน (แสดงเป็น "ผู้ใช้ที่ลบบัญชีแล้ว")
 */
final class AccountData
{
    public const DELETED_NAME = 'ผู้ใช้ที่ลบบัญชีแล้ว';

    /** เหตุผลที่ยังลบไม่ได้ (ว่าง = ลบได้) */
    public static function deleteBlockers(array $user): array
    {
        $why = [];
        if ($user['role'] === 'admin') {
            $why[] = 'บัญชีแอดมินลบเองไม่ได้ ให้แอดมินคนอื่นเปลี่ยนสิทธิ์เป็นผู้ใช้ทั่วไปก่อน';
        }
        $b = Payouts::balances((int) $user['id']);
        if ($b['hold'] + $b['available'] + $b['processing'] > 0) {
            $why[] = 'ยังมีรายได้จากการขายไฟล์ที่ยังไม่ได้โอน ' . Shop::baht($b['hold'] + $b['available'] + $b['processing'])
                   . ' — รอให้โอนครบก่อน (ดูที่หน้า "การโอนรายได้") แล้วจึงลบบัญชี';
        }
        return $why;
    }

    public static function delete(int $userId): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT id FROM users WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
            $st->execute([$userId]);
            if (!$st->fetchColumn()) { $pdo->rollBack(); return; }

            // สินค้าที่ลงขาย → ซ่อน (ลบไม่ได้: มีคำสั่งซื้อ/สิทธิดาวน์โหลดอ้างถึง)
            $st = $pdo->prepare("SELECT id, status FROM products WHERE seller_id = ? AND status <> 'hidden'");
            $st->execute([$userId]);
            foreach ($st->fetchAll() as $p) {
                $pdo->prepare("UPDATE products SET status = 'hidden' WHERE id = ?")->execute([$p['id']]);
                Shop::logEvent((int) $p['id'], null, 'account_deleted', $p['status'], 'hidden', 'ผู้ขายลบบัญชี');
            }
            $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE buyer_id = ? AND status = 'pending'")->execute([$userId]);

            foreach (['accountant_profiles', 'provider_positions', 'provider_profiles', 'seller_accounts', 'tax_plans', 'password_resets', 'email_verifications'] as $t) {
                $pdo->prepare("DELETE FROM $t WHERE user_id = ?")->execute([$userId]);
            }
            $pdo->prepare('UPDATE contact_messages SET user_id = NULL WHERE user_id = ?')->execute([$userId]);

            $st = $pdo->prepare('SELECT email FROM users WHERE id = ?');
            $st->execute([$userId]);
            $pdo->prepare('DELETE FROM login_attempts WHERE login = ?')->execute([$st->fetchColumn()]);

            $av = $pdo->prepare('SELECT avatar_url FROM users WHERE id = ?');   // ลบไฟล์รูปโปรไฟล์ด้วย
            $av->execute([$userId]);
            if ($avUrl = $av->fetchColumn()) Uploads::deleteImage((string) $avUrl);
            // ล้างข้อมูลส่วนตัวในแถว users (อีเมลเดิมนำไปสมัครใหม่ได้)
            $pdo->prepare("UPDATE users SET email = ?, display_name = ?, phone = NULL, phone_login = NULL, avatar_url = NULL, role = 'buyer',
                    password_hash = ?, admin_pw = NULL, password_changed_at = ?, email_verified_at = NULL, totp_secret = NULL, totp_enabled_at = NULL, totp_last_step = NULL, deleted_at = NOW() WHERE id = ?")
                ->execute(["deleted-$userId@" . Auth::NO_EMAIL_DOMAIN, self::DELETED_NAME,
                           password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), date('Y-m-d H:i:s'), $userId]);
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }

    /** ข้อมูลทั้งหมดของผู้ใช้ (สำหรับดาวน์โหลดเป็น JSON) */
    public static function export(int $userId): array
    {
        $pdo = Database::pdo();
        $all = function (string $sql) use ($pdo, $userId): array {
            $st = $pdo->prepare($sql);
            $st->execute(array_fill(0, substr_count($sql, '?'), $userId));
            return $st->fetchAll();
        };
        $one = fn(string $sql) => $all($sql)[0] ?? null;

        return [
            'exported_at' => date('c'),
            'site'        => $GLOBALS['config']['app_name'],
            'account'     => $one('SELECT id, email, display_name, phone, role, email_verified_at, terms_accepted_at, created_at, updated_at FROM users WHERE id = ?'),
            'provider_profile'  => $one('SELECT * FROM provider_profiles WHERE user_id = ?'),
            'provider_positions'=> array_column($all('SELECT p.name FROM provider_positions pp JOIN positions p ON p.id = pp.position_id WHERE pp.user_id = ?'), 'name'),
            'accountant_profile'=> $one('SELECT * FROM accountant_profiles WHERE user_id = ?'),
            'leads_received'    => $all('SELECT l.* FROM leads l JOIN accountant_profiles a ON a.id = l.accountant_id WHERE a.user_id = ? ORDER BY l.id'),
            'seller_account'    => $one('SELECT * FROM seller_accounts WHERE user_id = ?'),
            'products'          => $all('SELECT id, title, slug, price_satang, status, created_at, approved_at FROM products WHERE seller_id = ? ORDER BY id'),
            'orders'            => array_map(function ($o) use ($pdo) {
                $st = $pdo->prepare('SELECT p.title, oi.price_satang FROM order_items oi JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?');
                $st->execute([$o['id']]);
                return $o + ['items' => $st->fetchAll()];
            }, $all('SELECT * FROM orders WHERE buyer_id = ? ORDER BY id')),
            'sales'             => $all('SELECT o.order_no, o.paid_at, p.title, oi.price_satang, oi.commission_satang, oi.seller_net_satang
                                         FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN products p ON p.id = oi.product_id
                                         WHERE oi.seller_id = ? AND o.status = \'paid\' ORDER BY o.id'),
            'payouts'           => $all('SELECT * FROM payouts WHERE seller_id = ? ORDER BY id'),
            'reviews_written'   => $all('SELECT id, product_id, accountant_id, rating, comment, created_at FROM reviews WHERE user_id = ? ORDER BY id'),
            'tax_plans'         => $all('SELECT * FROM tax_plans WHERE user_id = ? ORDER BY id'),
            'contact_messages'  => $all('SELECT id, topic, message, created_at, status FROM contact_messages WHERE user_id = ? ORDER BY id'),
        ];
    }
}
