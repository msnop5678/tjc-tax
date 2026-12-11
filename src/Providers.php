<?php
declare(strict_types=1);

/**
 * ข้อมูลผู้ให้บริการ (ยืนยันตัวตน): ต้องกรอกก่อนลงโปรไฟล์ในทำเนียบหรือลงขายไฟล์
 * - ชื่อ-นามสกุล, เลขบัตรประชาชน, ที่อยู่ตามบัตร  → เก็บไว้ยืนยันตัวตน ไม่แสดงต่อสาธารณะ
 * - รูปแบบงาน (ฟรีแลนซ์ / ฟูลไทม์) และตำแหน่งที่ทำได้ → แสดงในทำเนียบ ให้ผู้ว่าจ้างค้นหาได้ตรงความต้องการ
 */
final class Providers
{
    public const TITLES = ['นาย', 'นาง', 'นางสาว'];

    public const WORK_TYPES = [
        'freelance' => ['label' => 'ฟรีแลนซ์', 'desc' => 'รับงานเป็นครั้ง / รายเดือน / รายโปรเจกต์'],
        'fulltime'  => ['label' => 'งานประจำ (Full-time)', 'desc' => 'พร้อมเข้าทำงานประจำกับบริษัท'],
        'both'      => ['label' => 'ได้ทั้งสองแบบ', 'desc' => 'รับงานฟรีแลนซ์ และเปิดรับงานประจำ'],
    ];

    /** ใช้กรองในทำเนียบ: ฟรีแลนซ์ = freelance|both, ฟูลไทม์ = fulltime|both */
    public static function workTypeMatches(string $filter): array
    {
        return match ($filter) {
            'freelance' => ['freelance', 'both'],
            'fulltime'  => ['fulltime', 'both'],
            default     => [],
        };
    }

    public static function workLabel(?string $type): string
    {
        return self::WORK_TYPES[$type ?? '']['label'] ?? '';
    }

    public static function positions(): array
    {
        return Database::pdo()->query('SELECT id, name FROM positions ORDER BY sort, id')->fetchAll();
    }

    // ---------------- แอดมิน: จัดการรายการตำแหน่ง ----------------

    /** ตำแหน่งทั้งหมด + จำนวนคนที่เลือก */
    public static function positionsWithCount(): array
    {
        return Database::pdo()->query('SELECT p.id, p.name, p.sort, (SELECT COUNT(*) FROM provider_positions x WHERE x.position_id = p.id) used
                                       FROM positions p ORDER BY p.sort, p.id')->fetchAll();
    }

    /** คืนข้อความ error หรือ null ถ้าสำเร็จ */
    public static function savePosition(?int $id, string $name): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($name === '') return 'กรุณากรอกชื่อตำแหน่ง';
        if (mb_strlen($name) > 150) return 'ชื่อตำแหน่งยาวเกิน 150 ตัวอักษร';
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id FROM positions WHERE name = ? AND id <> ?');
        $st->execute([$name, (int) $id]);
        if ($st->fetchColumn()) return 'มีตำแหน่งชื่อนี้อยู่แล้ว';
        if ($id) {
            $pdo->prepare('UPDATE positions SET name = ? WHERE id = ?')->execute([$name, $id]);
        } else {
            $sort = (int) $pdo->query('SELECT COALESCE(MAX(sort), 0) + 10 FROM positions')->fetchColumn();
            $pdo->prepare('INSERT INTO positions (name, sort) VALUES (?, ?)')->execute([$name, $sort]);
        }
        return null;
    }

    /** เลื่อนขึ้น (-1) / ลง (+1) */
    public static function movePosition(int $id, int $dir): void
    {
        $ids = array_map('intval', array_column(self::positions(), 'id'));
        $i = array_search($id, $ids, true);
        $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
        if ($j === false || !isset($ids[$j])) return;
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        $st = Database::pdo()->prepare('UPDATE positions SET sort = ? WHERE id = ?');
        foreach ($ids as $k => $pid) $st->execute([($k + 1) * 10, $pid]);
    }

    /** ลบตำแหน่ง (เอาออกจากผู้ให้บริการที่เลือกไว้ด้วย) — ต้องเหลืออย่างน้อย 1 ตำแหน่ง */
    public static function deletePosition(int $id): ?string
    {
        $pdo = Database::pdo();
        if ((int) $pdo->query('SELECT COUNT(*) FROM positions')->fetchColumn() <= 1) return 'ต้องมีตำแหน่งอย่างน้อย 1 รายการ';
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM provider_positions WHERE position_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM positions WHERE id = ?')->execute([$id]);
        $pdo->commit();
        return null;
    }

    public static function find(int $userId): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM provider_profiles WHERE user_id = ?');
        $st->execute([$userId]);
        $p = $st->fetch();
        if (!$p) return null;
        $p['position_ids'] = self::positionIds($userId);
        return $p;
    }

    public static function exists(int $userId): bool
    {
        $st = Database::pdo()->prepare('SELECT 1 FROM provider_profiles WHERE user_id = ?');
        $st->execute([$userId]);
        return (bool) $st->fetchColumn();
    }

    /** @return int[] */
    public static function positionIds(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT position_id FROM provider_positions WHERE user_id = ? ORDER BY position_id');
        $st->execute([$userId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** [user_id => ['work_type' => ..., 'positions' => [ชื่อ...]]] สำหรับหลายคนในครั้งเดียว */
    public static function summaries(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if (!$userIds) return [];
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $pdo = Database::pdo();
        $out = [];
        $st = $pdo->prepare("SELECT user_id, work_type FROM provider_profiles WHERE user_id IN ($in)");
        $st->execute($userIds);
        foreach ($st->fetchAll() as $r) $out[(int) $r['user_id']] = ['work_type' => $r['work_type'], 'positions' => []];
        $st = $pdo->prepare("SELECT x.user_id, p.name FROM provider_positions x JOIN positions p ON p.id = x.position_id WHERE x.user_id IN ($in) ORDER BY p.sort, p.id");
        $st->execute($userIds);
        foreach ($st->fetchAll() as $r) {
            if (isset($out[(int) $r['user_id']])) $out[(int) $r['user_id']]['positions'][] = $r['name'];
        }
        return $out;
    }

    /** ตำบล/อำเภอ/จังหวัด ของรหัสไปรษณีย์ */
    public static function addressOptions(string $postcode): array
    {
        if (!preg_match('/^\d{5}$/', $postcode)) return [];
        $st = Database::pdo()->prepare('SELECT subdistrict, district, province FROM th_addresses WHERE postcode = ? ORDER BY province, district, subdistrict');
        $st->execute([$postcode]);
        return $st->fetchAll();
    }

    public static function addressExists(string $postcode, string $province, string $district, string $subdistrict): bool
    {
        $st = Database::pdo()->prepare('SELECT 1 FROM th_addresses WHERE postcode = ? AND province = ? AND district = ? AND subdistrict = ? LIMIT 1');
        $st->execute([$postcode, $province, $district, $subdistrict]);
        return (bool) $st->fetchColumn();
    }

    /** เก็บเฉพาะตัวเลข (รับเลขไทย ๐-๙ ด้วย) */
    public static function digits(string $s): string
    {
        $s = strtr($s, ['๐' => '0', '๑' => '1', '๒' => '2', '๓' => '3', '๔' => '4', '๕' => '5', '๖' => '6', '๗' => '7', '๘' => '8', '๙' => '9']);
        return preg_replace('/\D/', '', $s);
    }

    /** บอกให้ชัดว่าเลขบัตรผิดตรงไหน (null = ถูกต้อง) */
    public static function nationalIdProblem(string $id): ?string
    {
        if ($id === '') return 'กรุณากรอกเลขบัตรประชาชน 13 หลัก';
        if (strlen($id) !== 13) return 'เลขบัตรประชาชนต้องมี 13 หลัก (ตอนนี้กรอก ' . strlen($id) . ' หลัก)';
        if ($id[0] === '0') return 'เลขบัตรประชาชนไม่ขึ้นต้นด้วย 0';
        if (!Shop::validTaxId($id)) return 'เลขบัตรประชาชนไม่ถูกต้อง — ตัวเลขไม่ตรงกับหลักตรวจสอบ (หลักสุดท้าย) น่าจะพิมพ์ผิดบางหลัก กรุณาเทียบกับบัตรอีกครั้ง';
        return null;
    }

    /** ตรวจข้อมูลฟอร์ม คืน [ข้อมูลที่สะอาดแล้ว, position ids, errors] */
    public static function validate(int $userId, array $in): array
    {
        $one = fn(string $k, int $max) => str_limit(trim(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? ''))), $max);
        $d = [
            'title'        => $one('title', 20),
            'first_name'   => $one('first_name', 100),
            'last_name'    => $one('last_name', 100),
            'national_id'  => self::digits((string) ($in['national_id'] ?? '')),
            'address_line' => $one('address_line', 255),
            'postcode'     => preg_replace('/\D/', '', (string) ($in['postcode'] ?? '')),
            'province'     => $one('province', 100),
            'district'     => $one('district', 100),
            'subdistrict'  => $one('subdistrict', 100),
            'work_type'    => (string) ($in['work_type'] ?? ''),
        ];
        $err = [];
        if (!in_array($d['title'], self::TITLES, true)) $err['title'] = 'กรุณาเลือกคำนำหน้าชื่อ';
        if ($d['first_name'] === '') $err['first_name'] = 'กรุณากรอกชื่อ';
        if ($d['last_name'] === '') $err['last_name'] = 'กรุณากรอกนามสกุล';
        if ($msg = self::nationalIdProblem($d['national_id'])) {
            $err['national_id'] = $msg;
        } else {
            $st = Database::pdo()->prepare('SELECT 1 FROM provider_profiles WHERE national_id = ? AND user_id <> ?');
            $st->execute([$d['national_id'], $userId]);
            if ($st->fetchColumn()) $err['national_id'] = 'เลขบัตรประชาชนนี้ถูกใช้ยืนยันตัวตนกับบัญชีอื่นแล้ว';
        }
        if (mb_strlen($d['address_line']) < 3) $err['address_line'] = 'กรุณากรอกรายละเอียดที่อยู่ (บ้านเลขที่ หมู่ ซอย ถนน)';
        if (!preg_match('/^\d{5}$/', $d['postcode'])) {
            $err['postcode'] = 'รหัสไปรษณีย์ 5 หลัก';
        } elseif (!self::addressOptions($d['postcode'])) {
            $err['postcode'] = 'ไม่พบรหัสไปรษณีย์นี้';
        } elseif (!self::addressExists($d['postcode'], $d['province'], $d['district'], $d['subdistrict'])) {
            $err['subdistrict'] = 'กรุณาเลือกจังหวัด อำเภอ และตำบล ให้ตรงกับรหัสไปรษณีย์';
        }
        if (!isset(self::WORK_TYPES[$d['work_type']])) $err['work_type'] = 'กรุณาเลือกรูปแบบงาน';

        $valid = array_map('intval', array_column(self::positions(), 'id'));
        $pos = array_values(array_unique(array_filter(array_map('intval', (array) ($in['positions'] ?? [])), fn($id) => in_array($id, $valid, true))));
        if (!$pos) $err['positions'] = 'เลือกตำแหน่ง / งานที่ทำได้อย่างน้อย 1 รายการ';
        if (empty($in['consent'])) $err['consent'] = 'กรุณายินยอมให้เก็บข้อมูลเพื่อยืนยันตัวตน';

        return [$d, $pos, $err];
    }

    /** บันทึก และเปลี่ยนบัญชีลูกค้าเป็นฝั่งนักบัญชี (ผู้ให้บริการ) */
    public static function save(int $userId, array $d, array $positionIds): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO provider_profiles (user_id, title, first_name, last_name, national_id, address_line, subdistrict, district, province, postcode, work_type, consent_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                           ON DUPLICATE KEY UPDATE title=VALUES(title), first_name=VALUES(first_name), last_name=VALUES(last_name), national_id=VALUES(national_id),
                             address_line=VALUES(address_line), subdistrict=VALUES(subdistrict), district=VALUES(district), province=VALUES(province),
                             postcode=VALUES(postcode), work_type=VALUES(work_type), consent_at=COALESCE(consent_at, NOW())')
                ->execute([$userId, $d['title'], $d['first_name'], $d['last_name'], $d['national_id'], $d['address_line'],
                           $d['subdistrict'], $d['district'], $d['province'], $d['postcode'], $d['work_type']]);
            $pdo->prepare('DELETE FROM provider_positions WHERE user_id = ?')->execute([$userId]);
            $ins = $pdo->prepare('INSERT INTO provider_positions (user_id, position_id) VALUES (?, ?)');
            foreach ($positionIds as $pid) $ins->execute([$userId, $pid]);
            $pdo->prepare("UPDATE users SET role = 'accountant' WHERE id = ? AND role IN ('buyer', 'seller')")->execute([$userId]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function fullName(array $p): string
    {
        return trim($p['title'] . $p['first_name'] . ' ' . $p['last_name']);
    }

    /** ที่อยู่เต็ม (กรุงเทพฯ ใช้ แขวง/เขต) */
    public static function fullAddress(array $p): string
    {
        $bkk = $p['province'] === 'กรุงเทพมหานคร';
        return trim($p['address_line'] . ' ' . ($bkk ? 'แขวง' : 'ตำบล') . $p['subdistrict'] . ' ' . ($bkk ? 'เขต' : 'อำเภอ') . $p['district']
            . ' ' . ($bkk ? '' : 'จังหวัด') . $p['province'] . ' ' . $p['postcode']);
    }

    /** 1-2345-xxxxx-xx-1 */
    public static function maskId(string $id): string
    {
        if (strlen($id) !== 13) return '';
        return $id[0] . '-' . substr($id, 1, 4) . '-xxxxx-xx-' . $id[12];
    }
}
