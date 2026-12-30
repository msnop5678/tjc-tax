<?php
declare(strict_types=1);

/**
 * รับชำระเงินผ่าน Opn Payments
 *
 * หลักความปลอดภัย:
 * - ไม่เชื่อข้อมูลจากเบราว์เซอร์หรือ webhook โดยตรง: ดึงสถานะ charge จาก Opn ด้วย secret key ทุกครั้ง
 * - ตรวจยอดเงิน, สกุลเงิน และเลขคำสั่งซื้อใน metadata ให้ตรงก่อนถือว่าจ่ายแล้ว
 * - เลขบัตรไม่ผ่านเซิร์ฟเวอร์เรา (Omise.js แปลงเป็น token ในเบราว์เซอร์)
 */
final class Payments
{
    /** อายุ QR (วินาที) เท่ากับเวลาที่หน้า pay.php รอผล ค่าเริ่มต้นของ Opn คือ 24 ชม. */
    private const QR_TTL = 900;
    /** ย้อนดูรายการที่ Opn กี่วินาทีตอน reconcile (เผื่อ cron หยุดไปหลายวัน) */
    private const RECONCILE_WINDOW = 7 * 86400;
    /** พักการจ่ายกี่วินาทีเมื่อไม่รู้ผลบัตร: ต้องนานกว่ารอบ cron (5 นาที) บวก 2 นาทีที่ reconcile รอ */
    private const CARD_HOLD = 600;

    /** โหมดจำลองใช้ได้เฉพาะตอนพัฒนา: บนเว็บจริง (debug = false) คืน 'off' ไม่อย่างนั้นใครก็กดรับไฟล์ที่ขายได้ฟรี */
    public static function provider(): string
    {
        $c = $GLOBALS['config'];
        return $c['payment']['provider'] === 'mock' && !$c['debug'] ? 'off' : $c['payment']['provider'];
    }

    public static function client(): OmiseClient
    {
        return OmiseClient::fromConfig();
    }

    private static function pdo(): PDO { return Database::pdo(); }

    public static function attempts(int $orderId): array
    {
        $st = self::pdo()->prepare('SELECT * FROM payment_attempts WHERE order_id = ? ORDER BY id DESC');
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    /** QR PromptPay ที่ยังใช้ได้ (ถ้ามี) */
    public static function activePromptPay(int $orderId): ?array
    {
        $st = self::pdo()->prepare("SELECT * FROM payment_attempts WHERE order_id = ? AND method = 'promptpay' AND status = 'pending'
            AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY id DESC LIMIT 1");
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }

    private static function metadata(array $order): array
    {
        return ['metadata' => ['order_id' => (string) $order['id'], 'order_no' => $order['order_no']]];
    }

    public static function createPromptPay(array $order): array
    {
        if ($existing = self::activePromptPay((int) $order['id'])) return $existing;
        $c = self::client();
        $src = $c->createSource((int) $order['total_satang'], 'promptpay');
        $charge = $c->createCharge([
            'amount'      => (int) $order['total_satang'],
            'currency'    => 'thb',
            'source'      => $src['id'],
            'expires_at'  => gmdate('Y-m-d\TH:i:s\Z', time() + self::QR_TTL),
            'description' => $GLOBALS['config']['app_name'] . ' ' . $order['order_no'],
            'return_uri'  => abs_url('pay-return.php?order=' . rawurlencode($order['order_no'])),
        ] + self::metadata($order));
        return self::saveAttempt($order, $charge, 'promptpay');
    }

    /** คืน attempt (ถ้ามี authorize_uri ต้องพาลูกค้าไปยืนยัน 3-D Secure) */
    public static function createCard(array $order, string $token): array
    {
        if (!preg_match('/^tokn_[A-Za-z0-9_]+$/', $token)) throw new InvalidArgumentException('token ไม่ถูกต้อง');
        $charge = self::client()->createCharge([
            'amount'      => (int) $order['total_satang'],
            'currency'    => 'thb',
            'card'        => $token,
            'description' => $GLOBALS['config']['app_name'] . ' ' . $order['order_no'],
            'return_uri'  => abs_url('pay-return.php?order=' . rawurlencode($order['order_no'])),
        ] + self::metadata($order));
        $attempt = self::saveAttempt($order, $charge, 'card');
        self::applyCharge($charge, 'card');
        return self::attemptByCharge($attempt['charge_id']);
    }

    private static function saveAttempt(array $order, array $charge, string $method): array
    {
        $qr = $charge['source']['scannable_code']['image']['download_uri'] ?? null;
        $expires = !empty($charge['expires_at']) ? date('Y-m-d H:i:s', strtotime($charge['expires_at'])) : null;
        // ตัดเงินผ่านทันทีก็บันทึกเป็น pending ก่อน ให้ applyCharge เปลี่ยนเป็น successful พร้อมกับคำสั่งซื้อ
        $status = self::normStatus($charge);
        if ($status === 'successful') $status = 'pending';
        self::pdo()->prepare('INSERT INTO payment_attempts (order_id, provider, charge_id, method, amount_satang, status, authorize_uri, qr_uri, expires_at, failure_message)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$order['id'], 'omise', $charge['id'], $method, (int) $charge['amount'], $status,
                $charge['authorize_uri'] ?? null, $qr, $expires, $charge['failure_message'] ?? null]);
        return self::attemptByCharge($charge['id']);
    }

    public static function attemptByCharge(string $chargeId): ?array
    {
        $st = self::pdo()->prepare('SELECT * FROM payment_attempts WHERE charge_id = ?');
        $st->execute([$chargeId]);
        return $st->fetch() ?: null;
    }

    private static function normStatus(array $charge): string
    {
        $s = (string) ($charge['status'] ?? 'pending');
        return in_array($s, ['pending', 'successful', 'failed', 'expired', 'reversed'], true) ? $s : 'pending';
    }

    /**
     * ดึงสถานะล่าสุดจาก Opn แล้วอัปเดตคำสั่งซื้อ
     * ใช้ได้ทั้งจาก webhook, หน้า return หลัง 3-D Secure และการ polling ของหน้า QR
     */
    public static function syncCharge(string $chargeId): ?array
    {
        $attempt = self::attemptByCharge($chargeId);
        if (!$attempt) return ConsultationPayments::syncCharge($chargeId);
        if (in_array($attempt['status'], ['successful', 'failed', 'expired', 'reversed', 'duplicate', 'refunded'], true)) return $attempt;
        $charge = self::client()->retrieveCharge($chargeId);
        self::applyCharge($charge, $attempt['method']);
        return self::attemptByCharge($chargeId);
    }

    /** ตรวจทุก attempt ที่ยังค้างของคำสั่งซื้อ (เผื่อ webhook มาไม่ถึง เช่นตอนรันบนเครื่องตัวเอง) */
    public static function syncOrder(array $order): array
    {
        foreach (self::attempts((int) $order['id']) as $a) {
            if ($a['status'] === 'pending') {
                try { self::syncCharge($a['charge_id']); } catch (Throwable $ex) { error_log('[payments] sync ' . $a['charge_id'] . ': ' . $ex->getMessage()); }
            }
        }
        return Shop::order((int) $order['id']);
    }

    /**
     * เทียบกับ Opn โดยไม่รอ webhook (tools/cron/sync-payments.php)
     * 1) รายการที่ยังค้างในระบบ รวมของคำสั่งซื้อที่ยกเลิกแล้ว  2) charge ที่ตัดเงินผ่านแต่ระบบไม่เคยบันทึก
     */
    public static function reconcile(): array
    {
        $r = ['settled' => 0, 'adopted' => 0, 'error' => 0];
        $try = function (string $chargeId, callable $fn) use (&$r): void {
            try { $fn(); } catch (Throwable $ex) { $r['error']++; error_log("[payments] reconcile $chargeId: " . $ex->getMessage()); }
        };
        $from = time() - self::RECONCILE_WINDOW;
        $st = self::pdo()->prepare("SELECT charge_id FROM payment_attempts WHERE provider = 'omise' AND status = 'pending' AND created_at > ?
            UNION ALL SELECT charge_id FROM consultation_payment_attempts WHERE provider = 'omise' AND status = 'pending' AND created_at > ?");
        $st->execute(array_fill(0, 2, date('Y-m-d H:i:s', $from)));
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $try($id, function () use ($id, &$r) { if ((self::syncCharge($id)['status'] ?? 'pending') !== 'pending') $r['settled']++; });
        }

        $offset = 0;
        do {
            try { $page = self::client()->listCharges($from, $offset); } catch (Throwable $ex) {
                $r['error']++;
                error_log('[payments] reconcile list: ' . $ex->getMessage());
                break;
            }
            foreach ($page['data'] ?? [] as $c) {
                // รายการที่เพิ่งสร้าง: คำขอของลูกค้าอาจกำลังบันทึกอยู่ รอรอบหน้า
                if (($c['status'] ?? '') !== 'successful' || strtotime((string) ($c['created_at'] ?? '')) > time() - 120) continue;
                if (self::attemptByCharge($c['id']) || ConsultationPayments::attemptByCharge($c['id'])) continue;
                $try($c['id'], function () use ($c, &$r) { if (self::adopt($c['id'])) $r['adopted']++; });
            }
            $offset += 100;
        } while (!empty($page['data']) && $offset < (int) ($page['total'] ?? 0));
        return $r;
    }

    /** บันทึก charge ที่ระบบไม่เคยรู้จัก ถ้า metadata ชี้มาที่คำสั่งซื้อหรือนัดของเรา */
    private static function adopt(string $chargeId): bool
    {
        $charge = self::client()->retrieveCharge($chargeId);
        $method = empty($charge['card']) ? 'promptpay' : 'card';
        if (($charge['metadata']['kind'] ?? '') === 'consultation') return ConsultationPayments::adopt($charge, $method);
        $order = Shop::order((int) ($charge['metadata']['order_id'] ?? 0));
        if (!$order || $order['order_no'] !== ($charge['metadata']['order_no'] ?? '')) return false;
        self::saveAttempt($order, $charge, $method);
        self::applyCharge($charge, $method);
        return true;
    }

    /** นำผล charge จาก Opn มาอัปเดตฐานข้อมูล */
    private static function applyCharge(array $charge, string $method): void
    {
        $attempt = self::attemptByCharge((string) $charge['id']);
        if (!$attempt) return;
        $status = self::normStatus($charge);
        $order = Shop::order((int) $attempt['order_id']);

        if ($status === 'successful') {
            // ตรวจว่าเป็นเงินของคำสั่งซื้อนี้จริง ยอดตรง สกุลเงินตรง
            $problem = null;
            if (strtolower((string) ($charge['currency'] ?? '')) !== 'thb') $problem = 'สกุลเงินไม่ใช่ THB';
            elseif ((int) $charge['amount'] !== (int) $order['total_satang']) $problem = 'ยอดเงินไม่ตรงกับคำสั่งซื้อ';
            elseif ((string) ($charge['metadata']['order_id'] ?? '') !== (string) $order['id']) $problem = 'เลขคำสั่งซื้อไม่ตรง';
            if (!($charge['paid'] ?? false)) $problem ??= 'charge ยังไม่ถูกตัดเงิน';

            if ($problem) {
                self::updateAttempt($charge['id'], 'failed', "ตรวจสอบไม่ผ่าน: $problem");
                error_log("[payments] {$charge['id']} rejected: $problem");
                return;
            }
            $paidNow = Shop::markPaid((int) $order['id'], 'omise', $charge['id'], $method, json_encode($charge, JSON_UNESCAPED_UNICODE));
            if ($paidNow || self::paidBy((int) $order['id']) === $charge['id']) {
                self::updateAttempt($charge['id'], 'successful', null);
            } else {
                // ได้เงินแต่คำสั่งซื้อจ่ายแล้วด้วย charge อื่น (หรือถูกยกเลิกไปแล้ว) → ต้องคืนเงิน
                $why = $order['status'] === 'paid' ? 'คำสั่งซื้อนี้ชำระแล้วด้วยรายการอื่น (จ่ายซ้ำ)' : 'คำสั่งซื้ออยู่ในสถานะ ' . $order['status'];
                self::updateAttempt($charge['id'], 'duplicate', "ได้รับเงินแต่ $why — ต้องคืนเงินรายการนี้");
                error_log("[payments] duplicate payment {$charge['id']} for order {$order['order_no']}");
            }
            return;
        }
        self::updateAttempt($charge['id'], $status, $charge['failure_message'] ?? null);
    }

    /** แก้เฉพาะรายการที่ยัง pending: คำตอบเก่าที่มาช้าต้องไม่ทับผลที่สรุปแล้ว */
    private static function updateAttempt(string $chargeId, string $status, ?string $msg): void
    {
        self::pdo()->prepare('UPDATE payment_attempts SET status = ?, failure_message = ? WHERE charge_id = ? AND status = \'pending\'')
            ->execute([$status, $msg !== null ? mb_substr($msg, 0, 500) : null, $chargeId]);
    }

    private static function paidBy(int $orderId): ?string
    {
        $st = self::pdo()->prepare("SELECT provider_ref FROM payments WHERE order_id = ? AND status = 'successful' ORDER BY id LIMIT 1");
        $st->execute([$orderId]);
        $r = $st->fetchColumn();
        return $r === false ? null : (string) $r;
    }

    /**
     * Webhook จาก Opn: บันทึกเหตุการณ์ แล้ว sync charge จาก API (ไม่เชื่อ payload)
     * คืนข้อความสั้น ๆ สำหรับ log
     */
    public static function handleWebhook(string $raw): string
    {
        $ev = json_decode($raw, true);
        if (!is_array($ev) || ($ev['object'] ?? '') !== 'event' || empty($ev['id'])) return 'ignored: not an event';
        $chargeId = ($ev['data']['object'] ?? '') === 'charge' ? (string) ($ev['data']['id'] ?? '') : '';

        $ins = self::pdo()->prepare('INSERT IGNORE INTO payment_events (provider, event_id, event_key, charge_id, payload) VALUES (?, ?, ?, ?, ?)');
        $ins->execute(['omise', mb_substr((string) $ev['id'], 0, 100), mb_substr((string) ($ev['key'] ?? ''), 0, 60), $chargeId ?: null, $raw]);
        if ($ins->rowCount() === 0) {
            // note ว่าง = ครั้งก่อนทำไม่สำเร็จ (ตอบ 500 ไป) ให้ลองใหม่
            $st = self::pdo()->prepare('SELECT note FROM payment_events WHERE provider = ? AND event_id = ?');
            $st->execute(['omise', $ev['id']]);
            if ($st->fetchColumn() !== null) return 'duplicate event';
        }
        if ($chargeId === '' || !preg_match('/^chrg_[A-Za-z0-9_]+$/', $chargeId)) return 'no charge';

        $a = self::syncCharge($chargeId);
        $note = $a ? 'synced: ' . $a['status'] : 'unknown charge';
        self::pdo()->prepare('UPDATE payment_events SET note = ? WHERE provider = ? AND event_id = ?')->execute([$note, 'omise', $ev['id']]);
        return $note;
    }

    /** ข้อความแจ้งลูกค้าเมื่อบัตรถูกปฏิเสธ (จาก failure_code ของ Opn) */
    /**
     * ส่งคำสั่งตัดบัตรแล้วแต่ไม่รู้ผล (เน็ตหลุด, Opn ตอบ 5xx) เงินอาจถูกตัดไปแล้ว: พักการจ่ายของหน้านี้ไว้ก่อน
     * คืน false ถ้ารู้แน่ว่าไม่ได้ตัด (token ผิดรูปแบบ หรือ Opn ปฏิเสธ)
     * shortcut: จำใน session จึงกันได้เฉพาะเบราว์เซอร์เดิม ถ้ายังมีการจ่ายซ้ำบ่อยให้ย้ายไปเก็บในฐานข้อมูล
     */
    public static function holdCard(Throwable $ex, string $page): bool
    {
        if ($ex instanceof InvalidArgumentException || ($ex instanceof OmiseApiError && $ex->getCode() < 500)) return false;
        $_SESSION['card_hold'][$page] = time() + self::CARD_HOLD;
        return true;
    }

    public static function cardOnHold(string $page): bool
    {
        return ($_SESSION['card_hold'][$page] ?? 0) > time();
    }

    public static function friendlyError(?string $msg): string
    {
        if (!$msg) return 'การชำระเงินไม่สำเร็จ กรุณาลองใหม่หรือเลือกวิธีอื่น';
        $map = [
            'insufficient' => 'ยอดเงินในบัตรไม่พอ',
            'stolen'       => 'บัตรถูกระงับ กรุณาติดต่อธนาคาร',
            'expired'      => 'บัตรหมดอายุ',
            'invalid'      => 'ข้อมูลบัตรไม่ถูกต้อง',
            'authentication' => 'ยืนยันตัวตน (OTP) ไม่สำเร็จ',
            'declined'     => 'ธนาคารปฏิเสธรายการ กรุณาติดต่อธนาคารหรือใช้บัตรอื่น',
        ];
        foreach ($map as $k => $th) if (stripos($msg, $k) !== false) return $th;
        return 'การชำระเงินไม่สำเร็จ (' . $msg . ')';
    }
}
