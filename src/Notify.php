<?php
declare(strict_types=1);

/**
 * เหตุการณ์ในระบบ → อีเมลแจ้งเตือน
 * ทุกเมธอดห้ามโยน exception ออกไป (อีเมลล้มเหลวต้องไม่ทำให้งานหลักล้ม)
 */
final class Notify
{
    private static function user(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT id, email, display_name, role FROM users WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    private static function safely(string $what, callable $fn): void
    {
        try { $fn(); } catch (Throwable $ex) { error_log("[notify] $what: " . $ex->getMessage()); }
    }

    public static function welcome(int $userId): void
    {
        self::safely('welcome', function () use ($userId) {
            if ($u = self::user($userId)) Mail::queue($u['email'], $u['display_name'], 'welcome');
        });
    }

    public static function newLead(int $accountantId, array $lead): void
    {
        self::safely('lead', function () use ($accountantId, $lead) {
            $st = Database::pdo()->prepare('SELECT a.office_name, u.email, u.display_name FROM accountant_profiles a JOIN users u ON u.id = a.user_id WHERE a.id = ?');
            $st->execute([$accountantId]);
            if (!$a = $st->fetch()) return;
            Mail::queue($a['email'], $a['display_name'], 'lead_new', [
                'officeName'  => $a['office_name'],
                'lead'        => $lead + ['phone' => '', 'email' => '', 'message' => ''],
                'sourceLabel' => ($lead['source'] ?? '') === 'tax_calculator' ? 'โปรแกรมคำนวณภาษี' : 'ทำเนียบนักบัญชี',
            ]);
        });
    }

    /** หลังชำระเงินสำเร็จ: ใบเสร็จถึงผู้ซื้อ + แจ้งผู้ขายแต่ละราย (+ แอดมิน ถ้าไฟล์หาย) */
    public static function orderPaid(int $orderId): void
    {
        self::safely('order', function () use ($orderId) {
            $order = Shop::order($orderId);
            if (!$order || $order['status'] !== 'paid') return;
            $items = array_map(fn($it) => $it + ['missing' => Shop::fileMissing((int) $it['product_id'])], Shop::orderItems($orderId));
            if ($missing = array_filter($items, fn($it) => $it['missing'])) {
                foreach (Database::pdo()->query("SELECT email, display_name FROM users WHERE role = 'admin'")->fetchAll() as $a) {
                    Mail::queue($a['email'], $a['display_name'], 'order_file_missing_admin', ['order' => $order, 'items' => $missing]);
                }
            }
            if ($buyer = self::user((int) $order['buyer_id'])) {
                Mail::queue($buyer['email'], $buyer['display_name'], 'order_paid_buyer', ['order' => $order, 'items' => $items]);
            }
            $bySeller = [];
            foreach ($items as $it) $bySeller[(int) $it['seller_id']][] = $it;
            foreach ($bySeller as $sellerId => $its) {
                // ของแจกฟรีไม่ต้องแจ้งผู้ขายทุกครั้ง (อาจมีหลายร้อยครั้งต่อวัน)
                $net = array_sum(array_map(fn($i) => (int) $i['seller_net_satang'], $its));
                if ($net === 0) continue;
                if ($s = self::user($sellerId)) {
                    Mail::queue($s['email'], $s['display_name'], 'order_sold_seller', ['order' => $order, 'items' => $its, 'netSatang' => $net]);
                }
            }
        });
    }

    /** แจ้งเตือนความปลอดภัย: รหัสผ่านถูกเปลี่ยน */
    public static function passwordChanged(int $userId, string $ip): void
    {
        self::safely('password-changed', function () use ($userId, $ip) {
            if (!$u = self::user($userId)) return;
            Mail::queue($u['email'], $u['display_name'], 'password_changed', [
                'changedAt' => thai_date(date('Y-m-d')) . ' เวลา ' . date('H:i') . ' น.',
                'ip'        => $ip !== '' ? $ip : '-',
            ]);
        });
    }

    public static function twoFactorChanged(int $userId, bool $enabled, string $ip): void
    {
        self::safely('two-factor-changed', function () use ($userId, $enabled, $ip) {
            if (!$u = self::user($userId)) return;
            Mail::queue($u['email'], $u['display_name'], 'two_factor_changed', [
                'enabled'   => $enabled,
                'changedAt' => thai_date(date('Y-m-d')) . ' เวลา ' . date('H:i') . ' น.',
                'ip'        => $ip !== '' ? $ip : '-',
            ]);
        });
    }

    public static function payoutPaid(int $payoutId): void
    {
        self::safely('payout-paid', function () use ($payoutId) {
            if (!($p = Payouts::find($payoutId)) || $p['status'] !== 'paid') return;
            Mail::queue($p['email'], $p['display_name'], 'payout_paid', ['payout' => $p]);
        });
    }

    public static function payoutFailed(int $payoutId): void
    {
        self::safely('payout-failed', function () use ($payoutId) {
            if (!($p = Payouts::find($payoutId)) || $p['status'] !== 'failed') return;
            Mail::queue($p['email'], $p['display_name'], 'payout_failed', ['payout' => $p]);
        });
    }

    /** ข้อความจากฟอร์มติดต่อเรา → แอดมินทุกคน (+ อีเมลบริษัทถ้าตั้งไว้) */
    public static function contactMessage(array $msg): void
    {
        self::safely('contact', function () use ($msg) {
            $to = Database::pdo()->query("SELECT email, display_name FROM users WHERE role = 'admin'")->fetchAll();
            if ($co = $GLOBALS['config']['company']['email'] ?? '') $to[] = ['email' => $co, 'display_name' => null];
            foreach (array_column($to, 'display_name', 'email') as $email => $name) {   // key = อีเมล → ไม่ส่งซ้ำ
                Mail::queue((string) $email, $name, 'contact_new_admin', ['msg' => $msg]);
            }
        });
    }

    public static function productSubmitted(int $productId): void
    {
        self::safely('submitted', function () use ($productId) {
            $p = Shop::find($productId);
            if (!$p) return;
            $admins = Database::pdo()->query("SELECT email, display_name FROM users WHERE role = 'admin'")->fetchAll();
            foreach ($admins as $a) {
                Mail::queue($a['email'], $a['display_name'], 'product_submitted_admin', ['product' => $p, 'sellerName' => $p['seller_name']]);
            }
        });
    }

    public static function productReviewed(int $productId, bool $approved, string $reason = ''): void
    {
        self::safely('reviewed', function () use ($productId, $approved, $reason) {
            $p = Shop::find($productId);
            if (!$p || !($s = self::user((int) $p['seller_id']))) return;
            Mail::queue($s['email'], $s['display_name'], $approved ? 'product_approved' : 'product_rejected', ['product' => $p, 'reason' => $reason]);
        });
    }

    /** แอดมินระงับ / ตีกลับ / เปิดขายสินค้าอีกครั้ง → แจ้งผู้ขาย */
    public static function productModerated(int $productId, string $action, string $reason = ''): void
    {
        self::safely('moderated', function () use ($productId, $action, $reason) {
            $p = Shop::find($productId);
            if (!$p || !($s = self::user((int) $p['seller_id'])) || $s['role'] === 'admin') return;   // สินค้าของเว็บเอง ไม่ต้องแจ้ง
            Mail::queue($s['email'], $s['display_name'], 'product_moderated', ['product' => $p, 'action' => $action, 'reason' => $reason]);
        });
    }

    public static function accountantReviewed(int $accountantId, int $reviewerId, int $rating, string $comment): void
    {
        self::safely('acc-review', function () use ($accountantId, $reviewerId, $rating, $comment) {
            $st = Database::pdo()->prepare('SELECT a.office_name, a.slug, u.email, u.display_name FROM accountant_profiles a JOIN users u ON u.id = a.user_id WHERE a.id = ?');
            $st->execute([$accountantId]);
            if (!($a = $st->fetch()) || !($r = self::user($reviewerId))) return;
            Mail::queue($a['email'], $a['display_name'], 'review_new', [
                'targetName' => $a['office_name'], 'rating' => $rating, 'comment' => $comment, 'reviewer' => $r['display_name'],
                'targetUrl' => abs_url('accountant.php?slug=' . rawurlencode($a['slug'])) . '#reviews',
            ]);
        });
    }

    public static function productReviewPosted(int $productId, int $reviewerId, int $rating, string $comment): void
    {
        self::safely('prod-review', function () use ($productId, $reviewerId, $rating, $comment) {
            $p = Shop::find($productId);
            if (!$p || !($s = self::user((int) $p['seller_id'])) || !($r = self::user($reviewerId))) return;
            Mail::queue($s['email'], $s['display_name'], 'review_new', [
                'targetName' => $p['title'], 'rating' => $rating, 'comment' => $comment, 'reviewer' => $r['display_name'],
                'targetUrl' => abs_url('product.php?slug=' . rawurlencode($p['slug'])) . '#reviews',
            ]);
        });
    }
}
