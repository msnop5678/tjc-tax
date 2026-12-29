<?php
declare(strict_types=1);

/** Micro-consultation offers and appointments. Amounts are stored in satang. */
final class Consultations
{
    public static function offerForAccountant(int $accountantId): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM consultation_offers WHERE accountant_id = ?');
        $st->execute([$accountantId]);
        return $st->fetch() ?: null;
    }

    public static function offerForUser(int $userId): ?array
    {
        $st = Database::pdo()->prepare('SELECT o.* FROM consultation_offers o JOIN accountant_profiles a ON a.id=o.accountant_id WHERE a.user_id=?');
        $st->execute([$userId]);
        return $st->fetch() ?: null;
    }

    public static function liveOffers(): array
    {
        return Database::pdo()->query("SELECT o.*, a.office_name, a.slug, a.province, a.is_verified, a.rating_avg, a.rating_count
            FROM consultation_offers o JOIN accountant_profiles a ON a.id=o.accountant_id
            WHERE o.is_active=1 ORDER BY a.is_verified DESC, a.rating_avg DESC, o.price_satang ASC")->fetchAll();
    }

    public static function saveOffer(int $accountantId, array $in): array
    {
        $duration = (int) ($in['duration_minutes'] ?? 30);
        $duration = in_array($duration, [15, 30], true) ? $duration : 30;
        $price = (int) preg_replace('/\D/', '', (string) ($in['price_baht'] ?? ''));
        $price = max(390, min(990, $price));
        $topics = str_limit(trim((string) ($in['topics'] ?? '')), 500);
        $intro = str_limit(trim((string) ($in['intro'] ?? '')), 2000);
        $note = str_limit(trim((string) ($in['meeting_note'] ?? '')), 500);
        $active = !empty($in['is_active']) ? 1 : 0;
        $pdo = Database::pdo();
        $pdo->prepare('INSERT INTO consultation_offers (accountant_id,is_active,duration_minutes,price_satang,topics,intro,meeting_note)
            VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE is_active=VALUES(is_active),duration_minutes=VALUES(duration_minutes),price_satang=VALUES(price_satang),topics=VALUES(topics),intro=VALUES(intro),meeting_note=VALUES(meeting_note)')
            ->execute([$accountantId, $active, $duration, $price * 100, $topics ?: null, $intro ?: null, $note ?: null]);
        return self::offerForAccountant($accountantId);
    }

    public static function availableAt(int $offerId, string $at, int $duration): bool
    {
        $start = new DateTimeImmutable($at, new DateTimeZone('Asia/Bangkok'));
        $end = $start->modify("+$duration minutes")->format('Y-m-d H:i:s');
        $st = Database::pdo()->prepare('SELECT 1 FROM consultation_bookings
            WHERE offer_id=? AND status<>\'cancelled\' AND scheduled_at < ? AND DATE_ADD(scheduled_at, INTERVAL duration_minutes MINUTE) > ? LIMIT 1');
        $st->execute([$offerId, $end, $at]);
        return !$st->fetchColumn();
    }

    /** เวลาเริ่ม (Y-m-d\TH:i ทุก 15 นาที) ที่จองไม่ได้เพราะทับกับนัดอื่น เงื่อนไขเดียวกับ availableAt() */
    public static function busyTimes(int $offerId, int $duration): array
    {
        $st = Database::pdo()->prepare('SELECT scheduled_at, duration_minutes FROM consultation_bookings
            WHERE offer_id=? AND status<>\'cancelled\' AND DATE_ADD(scheduled_at, INTERVAL duration_minutes MINUTE) > ?');
        $st->execute([$offerId, date('Y-m-d H:i:s')]);
        $busy = [];
        foreach ($st->fetchAll() as $b) {
            $start = strtotime($b['scheduled_at']);
            for ($t = $start - $duration * 60 + 900; $t < $start + $b['duration_minutes'] * 60; $t += 900) $busy[date('Y-m-d\TH:i', $t)] = true;
        }
        return array_keys($busy);
    }

    public static function createBooking(array $offer, int $customerId, array $in): int
    {
        $at = trim((string) ($in['scheduled_at'] ?? ''));
        $dt = DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $at, new DateTimeZone('Asia/Bangkok'));
        $errors = DateTimeImmutable::getLastErrors();
        if (!$dt || ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) || $dt <= new DateTimeImmutable('+1 hour', new DateTimeZone('Asia/Bangkok'))) throw new InvalidArgumentException('กรุณาเลือกเวลานัดล่วงหน้าอย่างน้อย 1 ชั่วโมง');
        $hour = (int) $dt->format('G');
        $minute = (int) $dt->format('i');
        if ((int) $dt->format('N') > 6 || $hour < 9 || !in_array($minute, [0, 15, 30, 45], true)) throw new InvalidArgumentException('เลือกเวลาได้วันจันทร์–เสาร์ 09:00–19:00 น. (ทุก 15 นาที)');
        $scheduled = $dt->format('Y-m-d H:i:00');
        $topic = str_limit(trim((string) ($in['topic'] ?? '')), 150);
        $question = str_limit(trim((string) ($in['question'] ?? '')), 3000);
        if ($topic === '' || $question === '') throw new InvalidArgumentException('กรุณาระบุหัวข้อและรายละเอียดที่ต้องการปรึกษา');
        $phone = str_limit(trim((string) ($in['contact_phone'] ?? '')), 30);
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{9,20}$/', $phone)) throw new InvalidArgumentException('รูปแบบเบอร์โทรไม่ถูกต้อง');
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT * FROM consultation_offers WHERE id=? AND is_active=1 FOR UPDATE');
            $lock->execute([(int) $offer['id']]);
            $currentOffer = $lock->fetch();
            if (!$currentOffer) throw new InvalidArgumentException('ผู้เชี่ยวชาญปิดรับจองแล้ว กรุณาเลือกท่านอื่น');
            $duration = (int) $currentOffer['duration_minutes'];
            if ($dt->modify("+$duration minutes") > $dt->setTime(19, 0)) {
                throw new InvalidArgumentException('เวลานัดต้องสิ้นสุดไม่เกิน 19:00 น.');
            }
            if (!self::availableAt((int) $currentOffer['id'], $scheduled, (int) $currentOffer['duration_minutes'])) {
                throw new InvalidArgumentException('ช่วงเวลานี้ทับซ้อนกับนัดอื่นแล้ว กรุณาเลือกเวลาใหม่');
            }
            $st = $pdo->prepare('INSERT INTO consultation_bookings (offer_id,customer_id,scheduled_at,duration_minutes,price_satang,topic,question,contact_phone,status) VALUES (?,?,?,?,?,?,?,?,?)');
            $st->execute([(int)$currentOffer['id'], $customerId, $scheduled, (int)$currentOffer['duration_minutes'], (int)$currentOffer['price_satang'], $topic, $question, $phone ?: null, 'requested']);
            $bookingId = (int) $pdo->lastInsertId();
            $pdo->commit();
            return $bookingId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && $e->getCode() === '23000') throw new InvalidArgumentException('ช่วงเวลานี้ทับซ้อนกับนัดอื่นแล้ว กรุณาเลือกเวลาใหม่');
            throw $e;
        }
    }

    public static function bookingForCustomer(int $bookingId, int $userId): ?array
    {
        $st = Database::pdo()->prepare('SELECT b.*, a.office_name, a.slug, o.meeting_note
            FROM consultation_bookings b
            JOIN consultation_offers o ON o.id=b.offer_id
            JOIN accountant_profiles a ON a.id=o.accountant_id
            WHERE b.id=? AND b.customer_id=?');
        $st->execute([$bookingId, $userId]);
        return $st->fetch() ?: null;
    }

    public static function customerBookings(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT b.*, a.office_name, a.slug FROM consultation_bookings b JOIN consultation_offers o ON o.id=b.offer_id JOIN accountant_profiles a ON a.id=o.accountant_id WHERE b.customer_id=? ORDER BY b.scheduled_at DESC');
        $st->execute([$userId]); return $st->fetchAll();
    }

    public static function providerBookings(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT b.*, u.display_name customer_name, u.email customer_email FROM consultation_bookings b JOIN consultation_offers o ON o.id=b.offer_id JOIN accountant_profiles a ON a.id=o.accountant_id JOIN users u ON u.id=b.customer_id WHERE a.user_id=? ORDER BY b.scheduled_at ASC');
        $st->execute([$userId]); return $st->fetchAll();
    }

    public static function updateBooking(int $id, int $providerId, string $status, string $url, string $note): void
    {
        if (!in_array($status, ['requested','payment_pending','confirmed','completed','cancelled'], true)) throw new InvalidArgumentException('สถานะไม่ถูกต้อง');
        if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https')) {
            throw new InvalidArgumentException('ลิงก์ห้องประชุมต้องเป็น HTTPS');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT b.status FROM consultation_bookings b
                JOIN consultation_offers o ON o.id=b.offer_id
                JOIN accountant_profiles a ON a.id=o.accountant_id
                WHERE b.id=? AND a.user_id=? FOR UPDATE');
            $st->execute([$id, $providerId]);
            $current = $st->fetchColumn();
            if ($current === false) throw new InvalidArgumentException('ไม่พบรายการนัดหมาย');
            $transitions = [
                'requested' => ['requested', 'payment_pending', 'cancelled'],
                'payment_pending' => ['payment_pending', 'cancelled'],
                'confirmed' => ['confirmed', 'completed'],
                'completed' => ['completed'],
                'cancelled' => ['cancelled'],
            ];
            if (!in_array($status, $transitions[$current], true)) {
                throw new InvalidArgumentException('เปลี่ยนสถานะนี้ไม่ได้ กรุณาให้ลูกค้าชำระเงินก่อนยืนยันนัด');
            }
            if ($current === 'payment_pending' && $status === 'cancelled') {
                $payment = $pdo->prepare("SELECT 1 FROM consultation_payment_attempts
                    WHERE booking_id=? AND status='pending' AND (expires_at IS NULL OR expires_at>NOW()) LIMIT 1");
                $payment->execute([$id]);
                if ($payment->fetchColumn()) throw new InvalidArgumentException('มีรายการชำระเงินที่ยังใช้งานอยู่ กรุณารอให้หมดอายุก่อนยกเลิกนัด');
            }
            $pdo->prepare('UPDATE consultation_bookings SET status=?, meeting_url=?, provider_note=? WHERE id=?')
                ->execute([$status, $url ?: null, $note ?: null, $id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
