<?php
declare(strict_types=1);

/** Payment attempts for consultations, separate from shop orders and seller payouts. */
final class ConsultationPayments
{
    private static function pdo(): PDO { return Database::pdo(); }

    public static function attempts(int $bookingId): array
    {
        $st = self::pdo()->prepare('SELECT * FROM consultation_payment_attempts WHERE booking_id=? ORDER BY id DESC');
        $st->execute([$bookingId]);
        return $st->fetchAll();
    }

    public static function activePromptPay(int $bookingId): ?array
    {
        $st = self::pdo()->prepare("SELECT * FROM consultation_payment_attempts
            WHERE booking_id=? AND method='promptpay' AND status='pending'
              AND (expires_at IS NULL OR expires_at>NOW()) ORDER BY id DESC LIMIT 1");
        $st->execute([$bookingId]);
        return $st->fetch() ?: null;
    }

    public static function createPromptPay(array $booking): array
    {
        if ($existing = self::activePromptPay((int) $booking['id'])) return $existing;
        $client = Payments::client();
        $source = $client->createSource((int) $booking['price_satang'], 'promptpay');
        $charge = $client->createCharge([
            'amount' => (int) $booking['price_satang'],
            'currency' => 'thb',
            'source' => $source['id'],
            'description' => $GLOBALS['config']['app_name'] . ' consultation #' . $booking['id'],
            'return_uri' => abs_url('consultation-pay-return.php?booking=' . (int) $booking['id']),
            'metadata' => ['kind' => 'consultation', 'booking_id' => (string) $booking['id']],
        ]);
        return self::saveAttempt($booking, $charge, 'promptpay');
    }

    public static function createCard(array $booking, string $token): array
    {
        if (!preg_match('/^tokn_[A-Za-z0-9_]+$/', $token)) throw new InvalidArgumentException('token ไม่ถูกต้อง');
        $charge = Payments::client()->createCharge([
            'amount' => (int) $booking['price_satang'],
            'currency' => 'thb',
            'card' => $token,
            'description' => $GLOBALS['config']['app_name'] . ' consultation #' . $booking['id'],
            'return_uri' => abs_url('consultation-pay-return.php?booking=' . (int) $booking['id']),
            'metadata' => ['kind' => 'consultation', 'booking_id' => (string) $booking['id']],
        ]);
        $attempt = self::saveAttempt($booking, $charge, 'card');
        self::applyCharge($charge);
        return self::attemptByCharge($attempt['charge_id']);
    }

    private static function saveAttempt(array $booking, array $charge, string $method): array
    {
        $qr = $charge['source']['scannable_code']['image']['download_uri'] ?? null;
        $expires = !empty($charge['expires_at']) ? date('Y-m-d H:i:s', strtotime($charge['expires_at'])) : null;
        // ตัดเงินผ่านทันทีก็บันทึกเป็น pending ก่อน ให้ applyCharge เปลี่ยนเป็น successful พร้อมกับยืนยันนัด
        $status = self::normStatus($charge);
        if ($status === 'successful') $status = 'pending';
        self::pdo()->prepare('INSERT INTO consultation_payment_attempts
            (booking_id,provider,charge_id,method,amount_satang,status,authorize_uri,qr_uri,expires_at,failure_message)
            VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([
                $booking['id'], 'omise', $charge['id'], $method, (int) $charge['amount'],
                $status, $charge['authorize_uri'] ?? null, $qr, $expires,
                isset($charge['failure_message']) ? mb_substr((string) $charge['failure_message'], 0, 500) : null,
            ]);
        return self::attemptByCharge((string) $charge['id']);
    }

    public static function attemptByCharge(string $chargeId): ?array
    {
        $st = self::pdo()->prepare('SELECT * FROM consultation_payment_attempts WHERE charge_id=?');
        $st->execute([$chargeId]);
        return $st->fetch() ?: null;
    }

    public static function syncCharge(string $chargeId): ?array
    {
        $attempt = self::attemptByCharge($chargeId);
        if (!$attempt) return null;
        if (in_array($attempt['status'], ['successful', 'failed', 'expired', 'reversed', 'duplicate'], true)) return $attempt;
        self::applyCharge(Payments::client()->retrieveCharge($chargeId));
        return self::attemptByCharge($chargeId);
    }

    /** charge ที่ตัดเงินผ่านแต่ระบบไม่เคยบันทึก (ดู Payments::reconcile) */
    public static function adopt(array $charge, string $method): bool
    {
        $st = self::pdo()->prepare('SELECT * FROM consultation_bookings WHERE id=?');
        $st->execute([(int) ($charge['metadata']['booking_id'] ?? 0)]);
        if (!$booking = $st->fetch()) return false;
        // เทียบกับราคาของนัด ไม่ใช่ยอดใน charge เอง
        if ((int) $charge['amount'] !== (int) $booking['price_satang']) {
            error_log("[consultation-payments] {$charge['id']} ยอดเงินไม่ตรงกับนัด #{$booking['id']}");
            return false;
        }
        self::saveAttempt($booking, $charge, $method);
        self::applyCharge($charge);
        return true;
    }

    public static function syncBooking(int $bookingId, int $customerId): ?array
    {
        foreach (self::attempts($bookingId) as $attempt) {
            if ($attempt['status'] !== 'pending') continue;
            try {
                self::syncCharge($attempt['charge_id']);
            } catch (Throwable $ex) {
                error_log('[consultation-payments] sync ' . $attempt['charge_id'] . ': ' . $ex->getMessage());
            }
        }
        return Consultations::bookingForCustomer($bookingId, $customerId);
    }

    public static function mockPay(int $bookingId, int $customerId, string $method): void
    {
        if (!in_array($method, ['promptpay', 'card'], true)) throw new InvalidArgumentException('วิธีชำระเงินไม่ถูกต้อง');
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT id,price_satang,status FROM consultation_bookings WHERE id=? AND customer_id=? FOR UPDATE');
            $st->execute([$bookingId, $customerId]);
            $booking = $st->fetch();
            if (!$booking || $booking['status'] !== 'payment_pending') throw new InvalidArgumentException('รายการนี้ยังไม่พร้อมให้ชำระเงิน');
            $pdo->prepare('INSERT INTO consultation_payment_attempts (booking_id,provider,charge_id,method,amount_satang,status)
                VALUES (?,?,?,?,?,?)')->execute([
                $bookingId, 'mock', 'MOCK-CONSULT-' . bin2hex(random_bytes(8)), $method, $booking['price_satang'], 'successful',
            ]);
            $pdo->prepare("UPDATE consultation_bookings SET status='confirmed' WHERE id=?")->execute([$bookingId]);
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }

    private static function normStatus(array $charge): string
    {
        $status = (string) ($charge['status'] ?? 'pending');
        return in_array($status, ['pending', 'successful', 'failed', 'expired', 'reversed'], true) ? $status : 'pending';
    }

    /** webhook, หน้ากลับ และการเช็กสถานะเรียกพร้อมกันได้: แก้เฉพาะรายการที่ยัง pending ไม่เขียนทับผลที่สรุปแล้ว */
    private static function applyCharge(array $charge): void
    {
        $attempt = self::attemptByCharge((string) ($charge['id'] ?? ''));
        if (!$attempt) return;
        $status = self::normStatus($charge);
        if ($status !== 'successful') {
            self::pdo()->prepare('UPDATE consultation_payment_attempts SET status=?,failure_message=? WHERE charge_id=? AND status=\'pending\'')
                ->execute([$status, isset($charge['failure_message']) ? mb_substr((string) $charge['failure_message'], 0, 500) : null, $attempt['charge_id']]);
            return;
        }

        $problem = null;
        if (strtolower((string) ($charge['currency'] ?? '')) !== 'thb') $problem = 'สกุลเงินไม่ใช่ THB';
        elseif ((int) ($charge['amount'] ?? 0) !== (int) $attempt['amount_satang']) $problem = 'ยอดเงินไม่ตรง';
        elseif ((string) ($charge['metadata']['booking_id'] ?? '') !== (string) $attempt['booking_id']) $problem = 'เลขนัดหมายไม่ตรง';
        elseif (!($charge['paid'] ?? false)) $problem = 'charge ยังไม่ถูกตัดเงิน';
        if ($problem) {
            self::pdo()->prepare('UPDATE consultation_payment_attempts SET status=?,failure_message=? WHERE charge_id=? AND status=\'pending\'')
                ->execute(['failed', "ตรวจสอบไม่ผ่าน: $problem", $attempt['charge_id']]);
            error_log("[consultation-payments] {$attempt['charge_id']} rejected: $problem");
            return;
        }

        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT status FROM consultation_bookings WHERE id=? FOR UPDATE');
            $st->execute([(int) $attempt['booking_id']]);
            $bookingStatus = $st->fetchColumn();
            // อ่านซ้ำหลังได้ล็อก: คำขออื่นอาจสรุป charge นี้ไปแล้วระหว่างรอ
            $st = $pdo->prepare('SELECT status FROM consultation_payment_attempts WHERE charge_id=? FOR UPDATE');
            $st->execute([$attempt['charge_id']]);
            if ($st->fetchColumn() !== 'pending') { $pdo->rollBack(); return; }
            if ($bookingStatus === 'payment_pending') {
                $pdo->prepare("UPDATE consultation_bookings SET status='confirmed' WHERE id=?")->execute([(int) $attempt['booking_id']]);
                $pdo->prepare("UPDATE consultation_payment_attempts SET status='successful',failure_message=NULL WHERE charge_id=?")->execute([$attempt['charge_id']]);
            } else {
                $pdo->prepare("UPDATE consultation_payment_attempts SET status='duplicate',failure_message=? WHERE charge_id=?")
                    ->execute(['ได้รับเงินแล้ว แต่รายการนัดหมายอยู่ในสถานะ ' . (string) $bookingStatus . ' — ตรวจสอบ/คืนเงินรายการนี้', $attempt['charge_id']]);
                error_log("[consultation-payments] paid charge {$attempt['charge_id']} for booking {$attempt['booking_id']} in status " . (string) $bookingStatus);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }
}
