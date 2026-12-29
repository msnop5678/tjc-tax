<?php
declare(strict_types=1);

/**
 * โอนรายได้ให้ผู้ขาย
 *
 * ขั้นตอน: ยอดขาย (order_items ที่ชำระแล้ว) → พ้นระยะคุ้มครอง hold_days → แอดมินสร้างรอบโอน
 * → ดาวน์โหลดไฟล์โอนเงิน → โอนผ่านธนาคาร → บันทึก "โอนแล้ว" (ออกเลขที่ 50 ทวิ + แจ้งผู้ขาย)
 *   หรือ "โอนไม่สำเร็จ" (รายการกลับเข้ากองรอโอนรอบหน้า)
 *
 * กันจ่ายซ้ำด้วย payout_items.order_item_id UNIQUE: รายการขายหนึ่งรายการอยู่ได้ในการโอนเดียว
 */
final class Payouts
{
    public const STATUS_LABELS = ['pending' => 'รอโอน', 'paid' => 'โอนแล้ว', 'failed' => 'โอนไม่สำเร็จ'];
    public const ISSUE_LABELS = [
        'no_account'  => 'ยังไม่กรอกข้อมูลบัญชีรับเงิน',
        'unverified'  => 'แอดมินยังไม่ยืนยันบัญชี',
        'no_address'  => 'ยังไม่กรอกที่อยู่ (ต้องใช้ใน 50 ทวิ)',
        'below_min'   => 'ยอดยังไม่ถึงขั้นต่ำ',
    ];

    private static function pdo(): PDO { return Database::pdo(); }
    private static function cfg(): array { return $GLOBALS['config']['payout']; }

    public static function holdDays(): int { return (int) self::cfg()['hold_days']; }

    /** ยอดขายที่ชำระก่อนเวลานี้ถือว่าพ้นระยะคุ้มครองแล้ว */
    public static function cutoff(?int $now = null): string
    {
        return date('Y-m-d H:i:s', ($now ?? time()) - self::holdDays() * 86400);
    }

    /** ภาษีหัก ณ ที่จ่ายของยอดจ่ายหนึ่งครั้ง → [อัตรา %, ภาษี (สตางค์)] */
    public static function wht(int $grossSatang): array
    {
        $c = self::cfg();
        $rate = (float) $c['wht_rate'];
        if ($rate <= 0 || $grossSatang < (int) round((float) $c['wht_min_baht'] * 100)) return [0.0, 0];
        return [$rate, (int) round($grossSatang * $rate / 100)];
    }

    public static function companyConfigured(): bool
    {
        $c = $GLOBALS['config']['company'];
        return trim((string) $c['name']) !== '' && Shop::validTaxId((string) $c['tax_id']) && trim((string) $c['address']) !== '';
    }

    // ---------------- ยอดที่รอโอน ----------------

    /**
     * ยอดที่พร้อมเข้ารอบโอน แยกตามผู้ขาย พร้อมเหตุที่ยังโอนไม่ได้ (ถ้ามี)
     * ไม่รวมรายการที่ลูกค้ายังไม่ได้ไฟล์เพราะไฟล์หาย (Shop::undelivered) และรายการซื้อซ้ำที่รอคืนเงิน (Shop::repeatPurchases)
     * @return list<array{seller_id:int, seller_name:string, email:string, account:?array, item_ids:list<int>, item_count:int,
     *               gross:int, wht_rate:float, wht:int, net:int, period_start:string, period_end:string, issues:list<string>}>
     */
    public static function eligible(?string $cutoff = null): array
    {
        $st = self::pdo()->prepare("SELECT oi.id, oi.seller_id, oi.seller_net_satang, o.paid_at, u.display_name, u.email
            FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN users u ON u.id = oi.seller_id
            WHERE o.status = 'paid' AND o.paid_at <= ? AND oi.seller_net_satang > 0
              AND NOT EXISTS (SELECT 1 FROM payout_items pi WHERE pi.order_item_id = oi.id)
            ORDER BY oi.seller_id, o.paid_at, oi.id");
        $st->execute([$cutoff ?? self::cutoff()]);

        $held = array_flip(array_column([...Shop::undelivered(), ...Shop::repeatPurchases()], 'id'));
        $groups = [];
        foreach ($st->fetchAll() as $r) {
            if (isset($held[$r['id']])) continue;
            $sid = (int) $r['seller_id'];
            $g = &$groups[$sid];
            $g ??= ['seller_id' => $sid, 'seller_name' => $r['display_name'], 'email' => $r['email'], 'item_ids' => [], 'gross' => 0,
                    'period_start' => $r['paid_at'], 'period_end' => $r['paid_at']];
            $g['item_ids'][] = (int) $r['id'];
            $g['gross'] += (int) $r['seller_net_satang'];
            $g['period_end'] = $r['paid_at'];
            unset($g);
        }

        $min = (int) round((float) self::cfg()['min_payout_baht'] * 100);
        foreach ($groups as &$g) {
            $g['account'] = Shop::sellerAccount($g['seller_id']);
            $g['item_count'] = count($g['item_ids']);
            [$g['wht_rate'], $g['wht']] = self::wht($g['gross']);
            $g['net'] = $g['gross'] - $g['wht'];
            $issues = [];
            if (!$g['account']) $issues[] = 'no_account';
            else {
                if (!$g['account']['verified']) $issues[] = 'unverified';
                if (trim((string) $g['account']['address']) === '') $issues[] = 'no_address';
            }
            if ($g['gross'] < $min) $issues[] = 'below_min';
            $g['issues'] = $issues;
        }
        unset($g);
        return array_values($groups);
    }

    /**
     * สร้างรอบโอนจากผู้ขายที่พร้อม (ไม่มีปัญหาค้าง) คืน id รอบ หรือ null ถ้าไม่มีใครพร้อม
     * @param list<int>|null $onlySellers จำกัดเฉพาะผู้ขายเหล่านี้ (null = ทุกคนที่พร้อม)
     */
    public static function createBatch(int $adminId, string $note = '', ?array $onlySellers = null): ?int
    {
        $cutoff = self::cutoff();
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $ready = array_filter(self::eligible($cutoff), fn($g) => !$g['issues']
                && ($onlySellers === null || in_array($g['seller_id'], $onlySellers, true)));
            if (!$ready) {
                $pdo->rollBack();
                return null;
            }
            $pdo->prepare('INSERT INTO payout_batches (cutoff_at, created_by, note) VALUES (?, ?, ?)')
                ->execute([$cutoff, $adminId, $note !== '' ? $note : null]);
            $batchId = (int) $pdo->lastInsertId();

            $insPayout = $pdo->prepare('INSERT INTO payouts (batch_id, seller_id, period_start, period_end, item_count, gross_satang, wht_rate, wht_satang, net_satang,
                    entity_type, legal_name, tax_id, address, bank_code, bank_account) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insItem = $pdo->prepare('INSERT INTO payout_items (payout_id, order_item_id) VALUES (?, ?)');
            foreach ($ready as $g) {
                $a = $g['account'];
                $insPayout->execute([$batchId, $g['seller_id'], substr($g['period_start'], 0, 10), substr($g['period_end'], 0, 10), $g['item_count'],
                    $g['gross'], $g['wht_rate'], $g['wht'], $g['net'],
                    $a['entity_type'], $a['legal_name'], $a['tax_id'], $a['address'], $a['bank_code'], $a['bank_account']]);
                $payoutId = (int) $pdo->lastInsertId();
                // ถ้ามีรอบอื่นเก็บรายการเดียวกันไปพร้อมกัน UNIQUE จะล้มทั้งธุรกรรม → ไม่มีการจ่ายซ้ำ
                foreach ($g['item_ids'] as $oi) $insItem->execute([$payoutId, $oi]);
            }
            $pdo->commit();
            return $batchId;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    // ---------------- รอบโอน ----------------

    public static function batches(int $limit = 50): array
    {
        return self::pdo()->query('SELECT b.*, u.display_name AS created_by_name,
                COUNT(p.id) AS payout_count, COALESCE(SUM(p.net_satang), 0) AS net_total, COALESCE(SUM(p.wht_satang), 0) AS wht_total,
                SUM(p.status = \'pending\') AS pending_count, SUM(p.status = \'failed\') AS failed_count
            FROM payout_batches b LEFT JOIN payouts p ON p.batch_id = b.id LEFT JOIN users u ON u.id = b.created_by
            GROUP BY b.id ORDER BY b.id DESC LIMIT ' . max(1, $limit))->fetchAll();
    }

    public static function batch(int $id): ?array
    {
        $st = self::pdo()->prepare('SELECT * FROM payout_batches WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function batchPayouts(int $batchId): array
    {
        $st = self::pdo()->prepare('SELECT p.*, u.display_name, u.email FROM payouts p JOIN users u ON u.id = p.seller_id WHERE p.batch_id = ? ORDER BY p.id');
        $st->execute([$batchId]);
        return $st->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $st = self::pdo()->prepare('SELECT p.*, u.display_name, u.email FROM payouts p JOIN users u ON u.id = p.seller_id WHERE p.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** รายการขายในการโอนหนึ่งครั้ง (โอนไม่สำเร็จจะไม่มีรายการ เพราะคืนกลับกองรอโอนแล้ว) */
    public static function items(int $payoutId): array
    {
        $st = self::pdo()->prepare('SELECT oi.*, o.order_no, o.paid_at, pr.title FROM payout_items pi
            JOIN order_items oi ON oi.id = pi.order_item_id JOIN orders o ON o.id = oi.order_id JOIN products pr ON pr.id = oi.product_id
            WHERE pi.payout_id = ? ORDER BY o.paid_at, oi.id');
        $st->execute([$payoutId]);
        return $st->fetchAll();
    }

    /** บันทึกว่าโอนแล้ว: ออกเลขที่ 50 ทวิ (ถ้ามีการหักภาษี) แล้วแจ้งผู้ขาย */
    public static function markPaid(int $payoutId, string $transferRef, string $paidDate): bool
    {
        $ts = strtotime($paidDate);
        if ($ts === false || $ts > time() + 86400) throw new InvalidArgumentException('วันที่โอนไม่ถูกต้อง');
        $paidAt = date('Y-m-d', $ts) . ' ' . date('H:i:s');
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT * FROM payouts WHERE id = ? AND status = 'pending' FOR UPDATE");
            $st->execute([$payoutId]);
            if (!$p = $st->fetch()) {
                $pdo->rollBack();
                return false;
            }
            $docNo = null;
            if ((int) $p['wht_satang'] > 0) {
                // เลขที่เรียงต่อกันในแต่ละปี พ.ศ. ของวันที่จ่าย; ล็อกแถวที่ใช้นับเพื่อกันเลขซ้ำ
                $prefix = ((int) date('Y', $ts) + 543) . '/';
                $q = $pdo->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(wht_doc_no, ?) AS UNSIGNED)), 0) FROM payouts WHERE wht_doc_no LIKE ? FOR UPDATE');
                $q->execute([strlen($prefix) + 1, $prefix . '%']);
                $docNo = $prefix . sprintf('%06d', (int) $q->fetchColumn() + 1);
            }
            $pdo->prepare("UPDATE payouts SET status = 'paid', transfer_ref = ?, paid_at = ?, wht_doc_no = ?, failure_reason = NULL WHERE id = ?")
                ->execute([$transferRef !== '' ? $transferRef : null, $paidAt, $docNo, $payoutId]);
            self::refreshBatch($pdo, (int) $p['batch_id']);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        Notify::payoutPaid($payoutId);
        return true;
    }

    /** โอนไม่สำเร็จ (เช่น เลขบัญชีผิด): รายการขายกลับเข้ากองรอโอน รอบหน้าจะเก็บไปใหม่ */
    public static function markFailed(int $payoutId, string $reason): bool
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT * FROM payouts WHERE id = ? AND status = 'pending' FOR UPDATE");
            $st->execute([$payoutId]);
            if (!$p = $st->fetch()) {
                $pdo->rollBack();
                return false;
            }
            $pdo->prepare("UPDATE payouts SET status = 'failed', failure_reason = ? WHERE id = ?")->execute([$reason, $payoutId]);
            $pdo->prepare('DELETE FROM payout_items WHERE payout_id = ?')->execute([$payoutId]);
            self::refreshBatch($pdo, (int) $p['batch_id']);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        Notify::payoutFailed($payoutId);
        return true;
    }

    private static function refreshBatch(PDO $pdo, int $batchId): void
    {
        $pdo->prepare("UPDATE payout_batches SET status = IF(EXISTS(SELECT 1 FROM payouts WHERE batch_id = ? AND status = 'pending'), 'processing', 'completed') WHERE id = ?")
            ->execute([$batchId, $batchId]);
    }

    // ---------------- ฝั่งผู้ขาย ----------------

    /** ยอดของผู้ขาย (สตางค์): hold = อยู่ในระยะคุ้มครอง, available = รอเข้ารอบโอน, processing = อยู่ในรอบที่ยังไม่โอน, paid = โอนแล้ว (สุทธิ) */
    public static function balances(int $sellerId): array
    {
        $st = self::pdo()->prepare("SELECT
                COALESCE(SUM(CASE WHEN o.paid_at > ? THEN oi.seller_net_satang END), 0) AS hold,
                COALESCE(SUM(CASE WHEN o.paid_at <= ? THEN oi.seller_net_satang END), 0) AS available,
                MIN(CASE WHEN o.paid_at > ? THEN o.paid_at END) AS next_release
            FROM order_items oi JOIN orders o ON o.id = oi.order_id
            WHERE oi.seller_id = ? AND o.status = 'paid' AND oi.seller_net_satang > 0
              AND NOT EXISTS (SELECT 1 FROM payout_items pi WHERE pi.order_item_id = oi.id)");
        $cut = self::cutoff();
        $st->execute([$cut, $cut, $cut, $sellerId]);
        $b = $st->fetch();
        // พ้นระยะคุ้มครองแล้วแต่พักไว้เพราะไฟล์หายหรือรอคืนเงินที่ซื้อซ้ำ: ยังเป็นเงินค้างโอน จึงนับรวมใน hold
        $sum = fn(array $rows) => array_sum(array_map(fn($r) => (int) $r['seller_net_satang'], array_filter($rows,
            fn($r) => !$r['in_payout'] && $r['paid_at'] <= $cut)));
        $again = Shop::repeatPurchases($sellerId);
        $repeat = $sum($again);
        $held = $sum(array_filter(Shop::undelivered($sellerId), fn($r) => !in_array($r['id'], array_column($again, 'id'))));
        $st = self::pdo()->prepare("SELECT
                COALESCE(SUM(CASE WHEN status = 'pending' THEN net_satang END), 0) AS processing,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN net_satang END), 0) AS paid,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN wht_satang END), 0) AS wht_paid
            FROM payouts WHERE seller_id = ?");
        $st->execute([$sellerId]);
        $p = $st->fetch();
        return [
            'hold'         => (int) $b['hold'] + $held + $repeat,
            'held'         => $held,
            'repeat'       => $repeat,
            'available'    => (int) $b['available'] - $held - $repeat,
            'next_release' => $b['next_release'] ? date('Y-m-d H:i:s', strtotime($b['next_release']) + self::holdDays() * 86400) : null,
            'processing'   => (int) $p['processing'],
            'paid'         => (int) $p['paid'],
            'wht_paid'     => (int) $p['wht_paid'],
        ];
    }

    public static function sellerPayouts(int $sellerId): array
    {
        $st = self::pdo()->prepare('SELECT * FROM payouts WHERE seller_id = ? ORDER BY id DESC LIMIT 200');
        $st->execute([$sellerId]);
        return $st->fetchAll();
    }

    // ---------------- ไฟล์และรายงาน ----------------

    /** ไฟล์ CSV สำหรับโอนเงินผ่านธนาคาร (เฉพาะรายการที่ยังรอโอน) */
    public static function bankCsv(int $batchId): string
    {
        $banks = Shop::banks();
        $rows = [['ลำดับ', 'รหัสธนาคาร', 'ธนาคาร', 'เลขที่บัญชี', 'ชื่อบัญชี', 'จำนวนเงิน', 'อ้างอิง', 'อีเมล']];
        $i = 0;
        foreach (self::batchPayouts($batchId) as $p) {
            if ($p['status'] !== 'pending') continue;
            $rows[] = [++$i, $p['bank_code'], $banks[$p['bank_code']] ?? '', $p['bank_account'], $p['legal_name'],
                number_format($p['net_satang'] / 100, 2, '.', ''), self::ref($p), $p['email']];
        }
        return self::csv($rows);
    }

    /** เลขอ้างอิงที่ใส่ในรายการโอน (ผู้ขายเห็นใน statement) */
    public static function ref(array $p): string
    {
        return sprintf('PO%06d', (int) $p['id']);
    }

    /**
     * รายการหักภาษี ณ ที่จ่ายประจำเดือน (ใช้กรอก ภ.ง.ด.3 / ภ.ง.ด.53 ยื่นภายในวันที่ 7 ของเดือนถัดไป)
     * @param string $month รูปแบบ YYYY-MM (ค.ศ.)
     * @return array{pnd3: list<array>, pnd53: list<array>}
     */
    public static function whtReport(string $month): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) throw new InvalidArgumentException('month');
        $st = self::pdo()->prepare("SELECT * FROM payouts WHERE status = 'paid' AND wht_satang > 0 AND paid_at >= ? AND paid_at < ? + INTERVAL 1 MONTH ORDER BY paid_at, id");
        $st->execute([$month . '-01', $month . '-01']);
        $out = ['pnd3' => [], 'pnd53' => []];
        foreach ($st->fetchAll() as $r) $out[$r['entity_type'] === 'company' ? 'pnd53' : 'pnd3'][] = $r;
        return $out;
    }

    public static function whtCsv(array $rows, string $form): string
    {
        $c = self::cfg();
        $out = [['ลำดับ', 'เลขประจำตัวผู้เสียภาษี', 'ชื่อผู้มีเงินได้', 'ที่อยู่', 'วันที่จ่าย', 'ประเภทเงินได้', 'อัตราภาษี (%)', 'จำนวนเงินที่จ่าย', 'ภาษีที่หัก', 'เลขที่ 50 ทวิ']];
        $sumG = $sumW = 0;
        foreach ($rows as $i => $r) {
            $out[] = [$i + 1, $r['tax_id'], $r['legal_name'], $r['address'], thai_date($r['paid_at']), $c['wht_income_desc'],
                rtrim(rtrim((string) $r['wht_rate'], '0'), '.'), number_format($r['gross_satang'] / 100, 2, '.', ''),
                number_format($r['wht_satang'] / 100, 2, '.', ''), $r['wht_doc_no']];
            $sumG += (int) $r['gross_satang'];
            $sumW += (int) $r['wht_satang'];
        }
        $out[] = ['', '', 'รวม (' . $form . ')', '', '', '', '', number_format($sumG / 100, 2, '.', ''), number_format($sumW / 100, 2, '.', ''), ''];
        return self::csv($out);
    }

    /** CSV แบบ UTF-8 มี BOM (Excel เปิดภาษาไทยได้) และกันสูตรอันตรายในเซลล์ (CSV injection) */
    public static function csv(array $rows): string
    {
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($fh, array_map(function ($v) {
                $v = (string) $v;
                return preg_match('/^[=+\-@\t\r]/', $v) && !is_numeric($v) ? "'" . $v : $v;
            }, $row), ',', '"', '');
        }
        rewind($fh);
        $s = stream_get_contents($fh);
        fclose($fh);
        return $s;
    }

    /** จำนวนเงินเป็นตัวอักษรไทย เช่น 1,234.50 → หนึ่งพันสองร้อยสามสิบสี่บาทห้าสิบสตางค์ */
    public static function bahtText(int $satang): string
    {
        $baht = intdiv($satang, 100);
        $st = $satang % 100;
        if ($baht === 0 && $st === 0) return 'ศูนย์บาทถ้วน';
        $s = $baht > 0 ? self::thaiNumber($baht) . 'บาท' : '';
        return $s . ($st === 0 ? 'ถ้วน' : self::thaiNumber($st) . 'สตางค์');
    }

    private static function thaiNumber(int $n): string
    {
        if ($n >= 1000000) {
            $rest = $n % 1000000;
            return self::thaiNumber(intdiv($n, 1000000)) . 'ล้าน' . ($rest ? self::thaiNumber($rest) : '');
        }
        $digits = ['', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
        $units = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน'];
        $s = '';
        $str = (string) $n;
        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $d = (int) $str[$i];
            $pos = $len - $i - 1;
            if ($d === 0) continue;
            if ($pos === 1 && $d === 1) $s .= 'สิบ';
            elseif ($pos === 1 && $d === 2) $s .= 'ยี่สิบ';
            elseif ($pos === 0 && $d === 1 && $n > 9) $s .= 'เอ็ด';
            else $s .= $digits[$d] . $units[$pos];
        }
        return $s;
    }
}
