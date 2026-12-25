<?php
declare(strict_types=1);

/**
 * ข้อมูลทำเนียบนักบัญชี: ค้นหา, โปรไฟล์, บริการ, รีวิว, คำขอติดต่อ
 */
final class Accountants
{
    public const PER_PAGE = 12;

    public static function services(): array
    {
        return Database::pdo()->query('SELECT id, name FROM services ORDER BY id')->fetchAll();
    }

    /**
     * ค้นหา: q (ชื่อ/รายละเอียด), province, service (id), work (freelance|fulltime), position (id)
     * เรียงลำดับ: premium → pro → free, ยืนยันตัวตนก่อน, คะแนนรีวิว
     */
    public static function search(array $f, int $page = 1): array
    {
        $where = ['EXISTS (SELECT 1 FROM users u WHERE u.id = a.user_id AND u.deleted_at IS NULL)'];
        $args = [];
        if (($f['q'] ?? '') !== '') {
            $where[] = '(a.office_name LIKE ? OR a.description LIKE ? OR a.district LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($args, $like, $like, $like);
        }
        if (($f['province'] ?? '') !== '') {
            $where[] = 'a.province = ?';
            $args[] = $f['province'];
        }
        if (!empty($f['service'])) {
            $where[] = 'EXISTS (SELECT 1 FROM accountant_services s WHERE s.accountant_id = a.id AND s.service_id = ?)';
            $args[] = (int) $f['service'];
        }
        // รูปแบบงาน: ฟรีแลนซ์ / ฟูลไทม์ (คนที่เลือก "ได้ทั้งสองแบบ" ตรงทั้งคู่)
        if ($types = Providers::workTypeMatches((string) ($f['work'] ?? ''))) {
            $where[] = 'EXISTS (SELECT 1 FROM provider_profiles p WHERE p.user_id = a.user_id AND p.work_type IN (' . implode(',', array_fill(0, count($types), '?')) . '))';
            array_push($args, ...$types);
        }
        if (!empty($f['position'])) {
            $where[] = 'EXISTS (SELECT 1 FROM provider_positions x WHERE x.user_id = a.user_id AND x.position_id = ?)';
            $args[] = (int) $f['position'];
        }
        $whereSql = implode(' AND ', $where);
        $pdo = Database::pdo();

        $st = $pdo->prepare("SELECT COUNT(*) FROM accountant_profiles a WHERE $whereSql");
        $st->execute($args);
        $total = (int) $st->fetchColumn();

        $page = max(1, $page);
        $offset = ($page - 1) * self::PER_PAGE;
        $st = $pdo->prepare(
            "SELECT a.* FROM accountant_profiles a WHERE $whereSql
             ORDER BY FIELD(a.plan, 'premium', 'pro', 'free'), a.is_verified DESC, a.rating_avg DESC, a.rating_count DESC, a.id DESC
             LIMIT " . self::PER_PAGE . " OFFSET $offset"
        );
        $st->execute($args);
        $rows = $st->fetchAll();

        // บริการของแต่ละสำนักงาน (ดึงรวดเดียว)
        if ($rows) {
            $ids = array_column($rows, 'id');
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $pdo->prepare("SELECT x.accountant_id, s.name FROM accountant_services x JOIN services s ON s.id = x.service_id WHERE x.accountant_id IN ($in) ORDER BY s.id");
            $st->execute($ids);
            $map = [];
            foreach ($st->fetchAll() as $r) {
                $map[$r['accountant_id']][] = $r['name'];
            }
            $prov = Providers::summaries(array_column($rows, 'user_id'));
            foreach ($rows as &$row) {
                $row['service_names'] = $map[$row['id']] ?? [];
                $row['work_type'] = $prov[(int) $row['user_id']]['work_type'] ?? null;
                $row['position_names'] = $prov[(int) $row['user_id']]['positions'] ?? [];
            }
            unset($row);
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::PER_PAGE))];
    }

    public static function findBySlug(string $slug): ?array
    {
        $st = Database::pdo()->prepare('SELECT a.* FROM accountant_profiles a JOIN users u ON u.id = a.user_id WHERE a.slug = ? AND u.deleted_at IS NULL');
        $st->execute([$slug]);
        return $st->fetch() ?: null;
    }

    public static function findByUser(int $userId): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM accountant_profiles WHERE user_id = ?');
        $st->execute([$userId]);
        return $st->fetch() ?: null;
    }

    /** [service_id => price_from|null] */
    public static function serviceMap(int $accountantId): array
    {
        $st = Database::pdo()->prepare('SELECT service_id, price_from FROM accountant_services WHERE accountant_id = ?');
        $st->execute([$accountantId]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(int) $r['service_id']] = $r['price_from'] === null ? null : (int) $r['price_from'];
        }
        return $out;
    }

    public static function servicesWithPrice(int $accountantId): array
    {
        $st = Database::pdo()->prepare('SELECT s.name, x.price_from FROM accountant_services x JOIN services s ON s.id = x.service_id WHERE x.accountant_id = ? ORDER BY s.id');
        $st->execute([$accountantId]);
        return $st->fetchAll();
    }

    /** ตรวจข้อมูลฟอร์มโปรไฟล์ คืน [ข้อมูลที่สะอาดแล้ว, errors] */
    public static function validate(array $in): array
    {
        $d = [
            'office_name' => trim((string) ($in['office_name'] ?? '')),
            'province'    => trim((string) ($in['province'] ?? '')),
            'district'    => trim((string) ($in['district'] ?? '')),
            'address'     => trim((string) ($in['address'] ?? '')),
            'phone'       => trim((string) ($in['phone'] ?? '')),
            'line_id'     => trim((string) ($in['line_id'] ?? '')),
            'license_cpa' => trim((string) ($in['license_cpa'] ?? '')),
            'license_ta'  => trim((string) ($in['license_ta'] ?? '')),
            'description' => trim((string) ($in['description'] ?? '')),
        ];
        $err = [];
        if ($d['office_name'] === '' || mb_strlen($d['office_name']) > 200) $err['office_name'] = 'กรุณากรอกชื่อสำนักงาน (ไม่เกิน 200 ตัวอักษร)';
        if (!in_array($d['province'], thai_provinces(), true)) $err['province'] = 'กรุณาเลือกจังหวัด';
        if (mb_strlen($d['district']) > 100) $err['district'] = 'ยาวเกินไป';
        if (mb_strlen($d['address']) > 500) $err['address'] = 'ยาวเกินไป';
        if ($d['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{9,20}$/', $d['phone'])) $err['phone'] = 'รูปแบบเบอร์โทรไม่ถูกต้อง';
        if (mb_strlen($d['line_id']) > 100) $err['line_id'] = 'ยาวเกินไป';
        if (mb_strlen($d['license_cpa']) > 30) $err['license_cpa'] = 'ยาวเกินไป';
        if (mb_strlen($d['license_ta']) > 30) $err['license_ta'] = 'ยาวเกินไป';
        if (mb_strlen($d['description']) > 5000) $err['description'] = 'ไม่เกิน 5,000 ตัวอักษร';

        $valid = array_column(self::services(), 'id');
        $services = [];
        foreach ((array) ($in['services'] ?? []) as $sid) {
            $sid = (int) $sid;
            if (!in_array($sid, array_map('intval', $valid), true)) continue;
            $price = preg_replace('/[^0-9]/', '', (string) ($in['price'][$sid] ?? ''));
            $services[$sid] = $price === '' ? null : min((int) $price, 99999999);
        }
        if (!$services) $err['services'] = 'เลือกบริการอย่างน้อย 1 รายการ';

        return [$d, $services, $err];
    }

    public static function save(int $userId, array $d, array $services): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $existing = self::findByUser($userId);
            if ($existing) {
                $id = (int) $existing['id'];
                $st = $pdo->prepare('UPDATE accountant_profiles SET office_name=?, province=?, district=?, address=?, phone=?, line_id=?, license_cpa=?, license_ta=?, description=? WHERE id=?');
                $st->execute([...array_values($d), $id]);
                // เปลี่ยน/เพิ่มเลขใบอนุญาต CPA/TA หลังแอดมินยืนยันแล้ว → ต้องตรวจใหม่ (ป้ายใบอนุญาตแสดงเฉพาะที่ตรวจแล้ว)
                $licenseChanged = fn(string $k) => $d[$k] !== '' && $d[$k] !== (string) $existing[$k];
                if ($existing['is_verified'] && ($licenseChanged('license_cpa') || $licenseChanged('license_ta'))) {
                    $pdo->prepare('UPDATE accountant_profiles SET is_verified = 0 WHERE id = ?')->execute([$id]);
                }
            } else {
                $st = $pdo->prepare('INSERT INTO accountant_profiles (user_id, slug, office_name, province, district, address, phone, line_id, license_cpa, license_ta, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $st->execute([$userId, 'tmp-' . bin2hex(random_bytes(8)), ...array_values($d)]);
                $id = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE accountant_profiles SET slug = ? WHERE id = ?')->execute([self::makeSlug($d['office_name'], $id), $id]);
                $pdo->prepare("UPDATE users SET role = 'accountant' WHERE id = ? AND role = 'buyer'")->execute([$userId]);
            }

            $pdo->prepare('DELETE FROM accountant_services WHERE accountant_id = ?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO accountant_services (accountant_id, service_id, price_from) VALUES (?, ?, ?)');
            foreach ($services as $sid => $price) {
                $ins->execute([$id, $sid, $price]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return self::findByUser($userId);
    }

    /** slug: ตัวอักษรอังกฤษ/ตัวเลขจากชื่อ + id กันซ้ำ เช่น "abc-accounting-12" หรือ "office-12" */
    public static function makeSlug(string $name, int $id): string
    {
        $ascii = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-'));
        $ascii = substr($ascii, 0, 60);
        return ($ascii !== '' ? $ascii : 'office') . '-' . $id;
    }

    // ---------------- รีวิว ----------------
    public static function reviews(int $accountantId, int $limit = 20): array
    {
        $st = Database::pdo()->prepare('SELECT r.rating, r.comment, r.created_at, u.display_name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.accountant_id = ? ORDER BY r.created_at DESC LIMIT ' . (int) $limit);
        $st->execute([$accountantId]);
        return $st->fetchAll();
    }

    public static function hasReviewed(int $userId, int $accountantId): bool
    {
        $st = Database::pdo()->prepare('SELECT 1 FROM reviews WHERE user_id = ? AND accountant_id = ?');
        $st->execute([$userId, $accountantId]);
        return (bool) $st->fetchColumn();
    }

    public static function addReview(int $userId, int $accountantId, int $rating, string $comment): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO reviews (user_id, accountant_id, rating, comment) VALUES (?, ?, ?, ?)')
                ->execute([$userId, $accountantId, $rating, $comment !== '' ? $comment : null]);
            $pdo->prepare('UPDATE accountant_profiles a SET
                    rating_avg   = (SELECT COALESCE(AVG(rating), 0) FROM reviews WHERE accountant_id = a.id),
                    rating_count = (SELECT COUNT(*) FROM reviews WHERE accountant_id = a.id)
                WHERE a.id = ?')->execute([$accountantId]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    // ---------------- คำขอติดต่อ ----------------
    public static function addLead(int $accountantId, array $d): void
    {
        Database::pdo()->prepare('INSERT INTO leads (accountant_id, name, phone, email, message, source) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$accountantId, $d['name'], $d['phone'] ?: null, $d['email'] ?: null, $d['message'] ?: null, $d['source']]);
    }

    public static function leads(int $accountantId, ?string $status = null): array
    {
        $sql = 'SELECT * FROM leads WHERE accountant_id = ?';
        $args = [$accountantId];
        if ($status) {
            $sql .= ' AND status = ?';
            $args[] = $status;
        }
        $st = Database::pdo()->prepare($sql . ' ORDER BY created_at DESC LIMIT 200');
        $st->execute($args);
        return $st->fetchAll();
    }

    public static function leadCounts(int $accountantId): array
    {
        $st = Database::pdo()->prepare('SELECT status, COUNT(*) c FROM leads WHERE accountant_id = ? GROUP BY status');
        $st->execute([$accountantId]);
        $out = ['new' => 0, 'contacted' => 0, 'closed' => 0];
        foreach ($st->fetchAll() as $r) $out[$r['status']] = (int) $r['c'];
        return $out;
    }

    public static function setLeadStatus(int $accountantId, int $leadId, string $status): void
    {
        if (!in_array($status, ['new', 'contacted', 'closed'], true)) return;
        Database::pdo()->prepare('UPDATE leads SET status = ? WHERE id = ? AND accountant_id = ?')
            ->execute([$status, $leadId, $accountantId]);
    }
}
