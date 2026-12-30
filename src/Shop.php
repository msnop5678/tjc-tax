<?php
declare(strict_types=1);

/**
 * ร้านขายไฟล์บัญชี: สินค้า, ตะกร้า, คำสั่งซื้อ, สิทธิ์ดาวน์โหลด, รีวิว, ยอดขาย
 * เงินทุกจำนวนเก็บเป็นสตางค์ (satang)
 */
final class Shop
{
    public const PER_PAGE = 12;
    public const STATUS_LABELS = [
        'draft' => 'ร่าง', 'pending' => 'รอตรวจสอบ', 'approved' => 'วางขายแล้ว', 'rejected' => 'ไม่ผ่านการตรวจ', 'hidden' => 'ซ่อน', 'suspended' => 'ระงับโดยผู้ดูแล',
    ];
    public const LICENSE_LABELS = [
        'single_business' => 'ใช้ได้ 1 กิจการ',
        'multi_business'  => 'ใช้ได้หลายกิจการ (เช่น สำนักงานบัญชีใช้กับลูกค้า)',
        'personal'        => 'ใช้ส่วนตัวเท่านั้น',
    ];

    private static function pdo(): PDO { return Database::pdo(); }

    public static function baht(int|string $satang): string
    {
        $s = (int) $satang;
        return $s === 0 ? 'ฟรี' : '฿' . number_format($s / 100, $s % 100 ? 2 : 0);
    }

    public static function categories(): array
    {
        return self::pdo()->query('SELECT c.id, c.name, c.slug,
                (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status = \'approved\') AS n
            FROM categories c ORDER BY c.id')->fetchAll();
    }

    // ---------------- หน้าร้าน ----------------
    public static function search(array $f, int $page = 1): array
    {
        $where = ["p.status = 'approved'"];
        $args = [];
        if (($f['q'] ?? '') !== '') {
            $where[] = '(p.title LIKE ? OR p.description LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($args, $like, $like);
        }
        if (!empty($f['category'])) {
            $where[] = 'p.category_id = ?';
            $args[] = (int) $f['category'];
        }
        if (!empty($f['free'])) {
            $where[] = 'p.price_satang = 0';
        }
        $order = match ($f['sort'] ?? '') {
            'new'        => 'p.approved_at DESC, p.id DESC',
            'price_asc'  => 'p.price_satang ASC, p.id DESC',
            'price_desc' => 'p.price_satang DESC, p.id DESC',
            'rating'     => 'p.rating_avg DESC, p.rating_count DESC',
            default      => 'p.sales_count DESC, p.rating_avg DESC, p.id DESC',
        };
        $w = implode(' AND ', $where);

        $st = self::pdo()->prepare("SELECT COUNT(*) FROM products p WHERE $w");
        $st->execute($args);
        $total = (int) $st->fetchColumn();

        $page = max(1, $page);
        $st = self::pdo()->prepare(
            "SELECT p.*, u.display_name AS seller_name, c.name AS category_name,
                    (SELECT url FROM product_images i WHERE i.product_id = p.id ORDER BY sort_order, id LIMIT 1) AS cover
             FROM products p JOIN users u ON u.id = p.seller_id LEFT JOIN categories c ON c.id = p.category_id
             WHERE $w ORDER BY $order LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE)
        );
        $st->execute($args);
        return ['rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::PER_PAGE))];
    }

    public static function find(int $id): ?array
    {
        $st = self::pdo()->prepare('SELECT p.*, u.display_name AS seller_name, c.name AS category_name
            FROM products p JOIN users u ON u.id = p.seller_id LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function findBySlug(string $slug): ?array
    {
        $st = self::pdo()->prepare('SELECT id FROM products WHERE slug = ?');
        $st->execute([$slug]);
        $id = $st->fetchColumn();
        return $id ? self::find((int) $id) : null;
    }

    public static function images(int $productId): array
    {
        $st = self::pdo()->prepare('SELECT id, url FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
        $st->execute([$productId]);
        return $st->fetchAll();
    }

    /** ไฟล์ที่ผู้ซื้อได้: เวอร์ชันล่าสุดที่ทีมงานตรวจผ่านแล้ว */
    public static function currentFile(int $productId): ?array
    {
        $st = self::pdo()->prepare("SELECT * FROM product_files WHERE product_id = ? AND approved_at IS NOT NULL AND scan_status <> 'infected' ORDER BY version DESC LIMIT 1");
        $st->execute([$productId]);
        return $st->fetch() ?: null;
    }

    /** ไฟล์ล่าสุดที่ผู้ขายอัปโหลด อาจยังไม่ผ่านการตรวจ ห้ามส่งให้ผู้ซื้อ */
    public static function newestFile(int $productId): ?array
    {
        $st = self::pdo()->prepare("SELECT * FROM product_files WHERE product_id = ? AND scan_status <> 'infected' ORDER BY version DESC LIMIT 1");
        $st->execute([$productId]);
        return $st->fetch() ?: null;
    }

    public static function canView(array $p, ?array $user): bool
    {
        if ($p['status'] === 'approved') return true;
        if (!$user) return false;
        return (int) $user['id'] === (int) $p['seller_id'] || Team::can($user, 'products_review', 'products_manage') || self::owns((int) $user['id'], (int) $p['id']);
    }

    // ---------------- ผู้ขาย ----------------
    public static function sellerAccount(int $userId): ?array
    {
        $st = self::pdo()->prepare('SELECT * FROM seller_accounts WHERE user_id = ?');
        $st->execute([$userId]);
        return $st->fetch() ?: null;
    }

    public static function saveSellerAccount(int $userId, array $d): void
    {
        // เปลี่ยนเลขผู้เสียภาษี / ธนาคาร / เลขบัญชี / ชื่อ → ต้องให้แอดมินยืนยันใหม่ก่อนโอนเงิน
        self::pdo()->prepare('INSERT INTO seller_accounts (user_id, legal_name, entity_type, tax_id, address, bank_code, bank_account) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                verified = IF(tax_id = VALUES(tax_id) AND bank_code = VALUES(bank_code) AND bank_account = VALUES(bank_account) AND legal_name = VALUES(legal_name), verified, 0),
                legal_name = VALUES(legal_name), entity_type = VALUES(entity_type), tax_id = VALUES(tax_id), address = VALUES(address),
                bank_code = VALUES(bank_code), bank_account = VALUES(bank_account)')
            ->execute([$userId, $d['legal_name'], $d['entity_type'] ?? 'individual', $d['tax_id'], ($d['address'] ?? '') !== '' ? $d['address'] : null,
                $d['bank_code'], $d['bank_account']]);
    }

    /** เลขประจำตัวผู้เสียภาษี 13 หลัก ตรวจหลักสุดท้าย (check digit) */
    public static function validTaxId(string $id): bool
    {
        if (!preg_match('/^\d{13}$/', $id)) return false;
        $sum = 0;
        for ($i = 0; $i < 12; $i++) $sum += (int) $id[$i] * (13 - $i);
        return (11 - $sum % 11) % 10 === (int) $id[12];
    }

    public static function banks(): array
    {
        return [
            'BBL' => 'ธนาคารกรุงเทพ', 'KBANK' => 'ธนาคารกสิกรไทย', 'KTB' => 'ธนาคารกรุงไทย', 'SCB' => 'ธนาคารไทยพาณิชย์',
            'BAY' => 'ธนาคารกรุงศรีอยุธยา', 'TTB' => 'ธนาคารทหารไทยธนชาต', 'GSB' => 'ธนาคารออมสิน', 'BAAC' => 'ธ.ก.ส.',
            'UOB' => 'ธนาคารยูโอบี', 'CIMB' => 'ธนาคารซีไอเอ็มบี ไทย', 'KKP' => 'ธนาคารเกียรตินาคินภัทร', 'LHB' => 'ธนาคารแลนด์ แอนด์ เฮ้าส์',
            'GHB' => 'ธนาคารอาคารสงเคราะห์', 'TISCO' => 'ธนาคารทิสโก้',
        ];
    }

    /** สีประจำธนาคาร + ตัวย่อ สำหรับไอคอน (ถ้ามีไฟล์โลโก้จริงที่ public/assets/banks/CODE.svg|png จะใช้ไฟล์นั้นแทน) */
    public const BANK_STYLE = [
        'BBL'   => ['#1e4598', '#fff', 'BBL'],  'KBANK' => ['#138f2d', '#fff', 'K'],    'KTB'  => ['#1ba5e1', '#fff', 'KTB'],
        'SCB'   => ['#4e2e7f', '#fff', 'SCB'],  'BAY'   => ['#fec43b', '#5a4a42', 'BAY'], 'TTB' => ['#0050f0', '#fff', 'ttb'],
        'GSB'   => ['#eb198d', '#fff', 'GSB'],  'BAAC'  => ['#4b9b3a', '#fff', 'ธกส'], 'UOB'  => ['#0b3979', '#fff', 'UOB'],
        'CIMB'  => ['#c4161c', '#fff', 'CIMB'], 'KKP'   => ['#594b8c', '#fff', 'KKP'],  'LHB'  => ['#6d6e71', '#fff', 'LH'],
        'GHB'   => ['#f57d23', '#fff', 'GHB'],  'TISCO' => ['#12549f', '#fff', 'TISCO'],
    ];

    /** ข้อมูลไอคอนธนาคาร: ['logo' => url|null, 'bg', 'fg', 'short'] */
    public static function bankIcon(string $code): array
    {
        [$bg, $fg, $short] = self::BANK_STYLE[$code] ?? ['#8a8a8a', '#fff', mb_substr($code, 0, 3)];
        $logo = null;
        foreach (['svg', 'png', 'webp'] as $ext) {
            if (preg_match('/^[A-Z]+$/', $code) && is_file(APP_ROOT . "/public/assets/banks/$code.$ext")) { $logo = asset("banks/$code.$ext"); break; }
        }
        return ['logo' => $logo, 'bg' => $bg, 'fg' => $fg, 'short' => $short];
    }

    /** HTML ไอคอนธนาคาร (วงกลมสีประจำธนาคาร หรือโลโก้) */
    public static function bankBadge(string $code, bool $withName = true): string
    {
        $i = self::bankIcon($code);
        $name = self::banks()[$code] ?? $code;
        $icon = $i['logo']
            ? '<img class="bank-ico" src="' . e($i['logo']) . '" alt="" width="24" height="24">'
            : '<span class="bank-ico" style="background:' . e($i['bg']) . ';color:' . e($i['fg']) . '" aria-hidden="true" data-len="' . mb_strlen($i['short']) . '">' . e($i['short']) . '</span>';
        return '<span class="bank-badge" title="' . e($name) . '">' . $icon . ($withName ? '<span>' . e($name) . '</span>' : '') . '</span>';
    }

    public static function sellerProducts(int $userId): array
    {
        $st = self::pdo()->prepare('SELECT p.*, c.name AS category_name,
                (SELECT COALESCE(SUM(oi.seller_net_satang), 0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
                  WHERE oi.product_id = p.id AND o.status = \'paid\') AS net_satang
            FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.seller_id = ? ORDER BY p.updated_at DESC');
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    /**
     * สินค้าของผู้ขายทีละหน้า (account/products.php) counts = จำนวนตามสถานะของคำค้นนี้, all = ไม่สนคำค้น
     * เรียงตามที่ลงขายล่าสุด ไม่ใช่แก้ไขล่าสุด: กดซ่อนหรือมีคนซื้อแล้วรายการต้องไม่ย้ายหน้า
     */
    public static function sellerProductPage(int $userId, string $q, string $status, int $page, int $per = 20): array
    {
        $where = 'p.seller_id = ?';
        $args = [$userId];
        if ($q !== '') { $where .= ' AND p.title LIKE ?'; $args[] = '%' . addcslashes($q, '%_\\') . '%'; }
        $st = self::pdo()->prepare("SELECT p.status, COUNT(*) FROM products p WHERE $where GROUP BY p.status");
        $st->execute($args);
        $counts = $all = array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
        if ($q !== '') {
            $st = self::pdo()->prepare('SELECT status, COUNT(*) FROM products WHERE seller_id = ? GROUP BY status');
            $st->execute([$userId]);
            $all = array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
        }
        $total = $status === '' ? array_sum($counts) : ($counts[$status] ?? 0);
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($page, $pages));
        if ($status !== '') { $where .= ' AND p.status = ?'; $args[] = $status; }
        $st = self::pdo()->prepare("SELECT p.*, c.name AS category_name,
                (SELECT url FROM product_images i WHERE i.product_id = p.id ORDER BY sort_order, id LIMIT 1) AS cover,
                (SELECT COALESCE(SUM(oi.seller_net_satang), 0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
                  WHERE oi.product_id = p.id AND o.status = 'paid') AS net_satang
            FROM products p LEFT JOIN categories c ON c.id = p.category_id
            WHERE $where ORDER BY p.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
        $st->execute($args);
        return ['rows' => $st->fetchAll(), 'counts' => $counts, 'all' => $all, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** รายได้สุทธิจากสินค้าทุกชิ้นของผู้ขาย (สตางค์) */
    public static function sellerNet(int $userId): int
    {
        $st = self::pdo()->prepare("SELECT COALESCE(SUM(oi.seller_net_satang), 0) FROM order_items oi
            JOIN orders o ON o.id = oi.order_id JOIN products p ON p.id = oi.product_id WHERE p.seller_id = ? AND o.status = 'paid'");
        $st->execute([$userId]);
        return (int) $st->fetchColumn();
    }

    /** ตรวจข้อมูลฟอร์มสินค้า */
    public static function validateProduct(array $in): array
    {
        $cfg = $GLOBALS['config']['shop'];
        $d = [
            'title'        => trim((string) ($in['title'] ?? '')),
            'category_id'  => (int) ($in['category_id'] ?? 0),
            'description'  => trim((string) ($in['description'] ?? '')),
            'price_baht'   => trim(str_replace(',', '', (string) ($in['price'] ?? ''))),
            'license_type' => (string) ($in['license_type'] ?? 'single_business'),
        ];
        $err = [];
        if (mb_strlen($d['title']) < 5 || mb_strlen($d['title']) > 150) $err['title'] = 'ชื่อสินค้า 5–150 ตัวอักษร';
        if (!in_array($d['category_id'], array_map('intval', array_column(self::categories(), 'id')), true)) $err['category_id'] = 'กรุณาเลือกหมวดหมู่';
        if (mb_strlen($d['description']) < 30) $err['description'] = 'อธิบายสินค้าอย่างน้อย 30 ตัวอักษร (ใช้ทำอะไร มีชีตอะไรบ้าง ใช้กับโปรแกรมอะไร)';
        if (mb_strlen($d['description']) > 10000) $err['description'] = 'ไม่เกิน 10,000 ตัวอักษร';
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $d['price_baht'])) $err['price'] = 'กรอกราคาเป็นตัวเลข (0 = แจกฟรี)';
        elseif ((float) $d['price_baht'] < $cfg['min_price'] || (float) $d['price_baht'] > $cfg['max_price']) $err['price'] = 'ราคา ' . number_format($cfg['min_price']) . '–' . number_format($cfg['max_price']) . ' บาท';
        elseif ((float) $d['price_baht'] > 0 && (float) $d['price_baht'] < $cfg['min_paid_price']) $err['price'] = 'ราคาขั้นต่ำ ' . $cfg['min_paid_price'] . ' บาท (หรือ 0 = แจกฟรี)';
        if (!isset(self::LICENSE_LABELS[$d['license_type']])) $err['license_type'] = 'กรุณาเลือกสิทธิ์การใช้งาน';
        $d['price_satang'] = (int) round((float) $d['price_baht'] * 100);
        return [$d, $err];
    }

    /** บันทึกสินค้า (สร้างใหม่หรือแก้ไข) คืน id */
    public static function saveProduct(int $sellerId, array $d, ?array $existing, ?array $file, array $newImages, array $deleteImageIds, bool $submit): int
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            // แก้ไขสินค้าที่ขายอยู่ หรือกดส่งตรวจ → กลับไปรอตรวจใหม่
            $status = $submit ? 'pending' : ($existing && $existing['status'] !== 'approved' ? ($existing['status'] === 'pending' ? 'pending' : 'draft') : 'draft');
            if ($existing) {
                $id = (int) $existing['id'];
                $pdo->prepare('UPDATE products SET title=?, category_id=?, description=?, price_satang=?, license_type=?, status=?, reject_reason=NULL,
                        submitted_at = IF(? = \'pending\', NOW(), submitted_at) WHERE id = ? AND seller_id = ?')
                    ->execute([$d['title'], $d['category_id'], $d['description'], $d['price_satang'], $d['license_type'], $status, $status, $id, $sellerId]);
            } else {
                $pdo->prepare('INSERT INTO products (seller_id, category_id, title, slug, description, price_satang, license_type, status, submitted_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$sellerId, $d['category_id'], $d['title'], 'tmp-' . bin2hex(random_bytes(8)), $d['description'], $d['price_satang'],
                        $d['license_type'], $status, $status === 'pending' ? date('Y-m-d H:i:s') : null]);
                $id = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE products SET slug = ? WHERE id = ?')->execute([self::makeSlug($d['title'], $id), $id]);
            }

            if ($file) {
                $ver = (int) $pdo->query('SELECT COALESCE(MAX(version), 0) + 1 FROM product_files WHERE product_id = ' . $id)->fetchColumn();
                $scanned = ($file['scan_status'] ?? 'pending') === 'clean';
                $pdo->prepare('INSERT INTO product_files (product_id, storage_path, file_name, size_bytes, mime, sha256, version, scan_status, scanned_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$id, $file['storage_path'], $file['file_name'], $file['size_bytes'], $file['mime'], $file['sha256'], $ver,
                               $scanned ? 'clean' : 'pending', $scanned ? date('Y-m-d H:i:s') : null]);
            }
            // ชนิดไฟล์และ macro อ้างอิงไฟล์ล่าสุด
            $cur = $pdo->query("SELECT file_name FROM product_files WHERE product_id = $id ORDER BY version DESC LIMIT 1")->fetchColumn();
            if ($cur !== false) {
                $ext = strtolower(pathinfo($cur, PATHINFO_EXTENSION));
                $pdo->prepare('UPDATE products SET file_types = ?, has_macro = ? WHERE id = ?')
                    ->execute([$ext, (int) in_array($ext, $GLOBALS['config']['shop']['macro_files'], true), $id]);
            }

            foreach ($deleteImageIds as $imgId) {
                $st = $pdo->prepare('SELECT url FROM product_images WHERE id = ? AND product_id = ?');
                $st->execute([(int) $imgId, $id]);
                if ($url = $st->fetchColumn()) {
                    $pdo->prepare('DELETE FROM product_images WHERE id = ?')->execute([(int) $imgId]);
                    Uploads::deleteImage($url);
                }
            }
            $sort = (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = $id")->fetchColumn();
            foreach ($newImages as $url) {
                $pdo->prepare('INSERT INTO product_images (product_id, url, sort_order) VALUES (?, ?, ?)')->execute([$id, $url, ++$sort]);
            }
            $from = $existing['status'] ?? null;
            if ($submit || $from !== $status || !$existing) {
                self::logEvent($id, $sellerId, $submit ? 'submit' : ($existing ? 'edit' : 'create'), $from, $status);
            }
            $pdo->commit();
            return $id;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function makeSlug(string $title, int $id): string
    {
        $ascii = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $title), '-'));
        return (substr($ascii, 0, 60) ?: 'file') . '-' . $id;
    }

    public static function setHidden(int $sellerId, int $productId, bool $hidden): bool
    {
        // สินค้าที่แอดมินระงับ ผู้ขายเปิดเองไม่ได้ (เงื่อนไข status กันไว้แล้ว)
        $st = self::pdo()->prepare("UPDATE products SET status = ? WHERE id = ? AND seller_id = ? AND status = ?");
        $st->execute([$hidden ? 'hidden' : 'approved', $productId, $sellerId, $hidden ? 'approved' : 'hidden']);
        if ($st->rowCount() !== 1) return false;
        self::logEvent($productId, $sellerId, $hidden ? 'hide' : 'show', $hidden ? 'approved' : 'hidden', $hidden ? 'hidden' : 'approved');
        return true;
    }

    public static function sellerSales(int $sellerId): array
    {
        $st = self::pdo()->prepare("SELECT o.order_no, o.paid_at, p.title, oi.price_satang, oi.commission_satang, oi.seller_net_satang
            FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN products p ON p.id = oi.product_id
            WHERE oi.seller_id = ? AND o.status = 'paid' ORDER BY o.paid_at DESC LIMIT 500");
        $st->execute([$sellerId]);
        return $st->fetchAll();
    }

    // ---------------- ตะกร้า ----------------
    /** ล็อกอินอยู่ = ตะกร้าอยู่ในตาราง cart_items, ยังไม่ล็อกอิน = อยู่ใน session แล้วย้ายเข้าบัญชีเมื่อล็อกอิน */
    private static function cartUser(): ?int
    {
        $uid = Auth::id();
        if ($uid && !empty($_SESSION['cart'])) {
            foreach (array_keys($_SESSION['cart']) as $pid) self::cartSave($uid, (int) $pid);
            unset($_SESSION['cart']);
        }
        return $uid;
    }

    /** IGNORE: มีอยู่แล้ว หรือสินค้าถูกลบไปแล้ว ให้ข้าม */
    private static function cartSave(int $userId, int $productId): void
    {
        self::pdo()->prepare('INSERT IGNORE INTO cart_items (user_id, product_id) VALUES (?, ?)')->execute([$userId, $productId]);
    }

    public static function cartIds(): array
    {
        if (!$uid = self::cartUser()) return array_map('intval', array_keys($_SESSION['cart'] ?? []));
        $st = self::pdo()->prepare('SELECT product_id FROM cart_items WHERE user_id = ? ORDER BY created_at, product_id');
        $st->execute([$uid]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function cartAdd(int $productId): void
    {
        if ($uid = self::cartUser()) self::cartSave($uid, $productId);
        else $_SESSION['cart'][$productId] = true;
    }

    public static function cartRemove(int $productId): void
    {
        if ($uid = self::cartUser()) self::pdo()->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_id = ?')->execute([$uid, $productId]);
        else unset($_SESSION['cart'][$productId]);
    }

    public static function cartClear(): void
    {
        if ($uid = self::cartUser()) self::pdo()->prepare('DELETE FROM cart_items WHERE user_id = ?')->execute([$uid]);
        else unset($_SESSION['cart']);
    }

    public static function cartCount(): int { return count(self::cartIds()); }

    /** สินค้าในตะกร้าที่ยังซื้อได้ (วางขายอยู่, มีไฟล์ให้ดาวน์โหลด, ไม่ใช่ของตัวเอง, ยังไม่เคยซื้อ) */
    public static function cartItems(?int $userId): array
    {
        $ids = self::cartIds();
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = self::pdo()->prepare("SELECT p.id, p.title, p.slug, p.price_satang, p.file_types, p.seller_id, u.display_name AS seller_name,
                (SELECT url FROM product_images i WHERE i.product_id = p.id ORDER BY sort_order, id LIMIT 1) AS cover
            FROM products p JOIN users u ON u.id = p.seller_id WHERE p.id IN ($in) AND p.status = 'approved'");
        $st->execute($ids);
        $items = [];
        foreach ($st->fetchAll() as $p) {
            if ($userId && ((int) $p['seller_id'] === $userId || self::owns($userId, (int) $p['id']))) {
                self::cartRemove((int) $p['id']);
                continue;
            }
            if (self::fileMissing((int) $p['id'])) continue;
            $items[] = $p;
        }
        // เอาสินค้าที่ไม่อยู่แล้วออกจากตะกร้า
        foreach (array_diff($ids, array_map('intval', array_column($items, 'id'))) as $gone) self::cartRemove($gone);
        return $items;
    }

    // ---------------- คำสั่งซื้อ ----------------
    public static function createOrder(int $buyerId, array $items, array $invoice): array
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $total = array_sum(array_map(fn($i) => (int) $i['price_satang'], $items));
            $pdo->prepare('INSERT INTO orders (order_no, buyer_id, total_satang, invoice_name, invoice_tax_id, invoice_address) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute(['TMP-' . bin2hex(random_bytes(6)), $buyerId, $total, $invoice['name'] ?: null, $invoice['tax_id'] ?: null, $invoice['address'] ?: null]);
            $orderId = (int) $pdo->lastInsertId();
            $orderNo = sprintf('ORD-%d-%06d', (int) date('Y') + 543, $orderId);
            $pdo->prepare('UPDATE orders SET order_no = ? WHERE id = ?')->execute([$orderNo, $orderId]);

            // สินค้าของแอดมิน = เว็บขายเอง รายได้เข้าเว็บทั้งหมด (ไม่เข้ารอบโอนผู้ขาย)
            $commission = $pdo->prepare('SELECT u.role, s.commission_pct FROM users u LEFT JOIN seller_accounts s ON s.user_id = u.id WHERE u.id = ?');
            $ins = $pdo->prepare('INSERT INTO order_items (order_id, product_id, seller_id, price_satang, commission_satang, seller_net_satang) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($items as $it) {
                $commission->execute([$it['seller_id']]);
                $sr = $commission->fetch() ?: ['role' => '', 'commission_pct' => null];
                $pct = $sr['role'] === 'admin' ? 100.0 : (float) ($sr['commission_pct'] ?: 20);
                $price = (int) $it['price_satang'];
                $fee = (int) round($price * $pct / 100);
                $ins->execute([$orderId, $it['id'], $it['seller_id'], $price, $fee, $price - $fee]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        if ($total === 0) {
            self::markPaid($orderId, 'free', null, 'free', null);
        }
        return self::order($orderId);
    }

    public static function order(int $id): ?array
    {
        $st = self::pdo()->prepare('SELECT * FROM orders WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function orderByNo(string $no): ?array
    {
        $st = self::pdo()->prepare('SELECT * FROM orders WHERE order_no = ?');
        $st->execute([$no]);
        return $st->fetch() ?: null;
    }

    public static function orderItems(int $orderId): array
    {
        $st = self::pdo()->prepare('SELECT oi.*, p.title, p.slug FROM order_items oi JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?');
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    /**
     * ยืนยันการชำระเงิน: เรียกจาก webhook ของผู้ให้บริการ (หรือหน้าจำลอง)
     * ทำซ้ำได้ปลอดภัย (idempotent): ถ้าจ่ายแล้วจะไม่ทำอะไรซ้ำ
     */
    public static function markPaid(int $orderId, string $provider, ?string $ref, ?string $method, ?string $raw): bool
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $st->execute([$orderId]);
            $o = $st->fetch();
            if (!$o || $o['status'] !== 'pending') {
                $pdo->rollBack();
                return false;
            }
            $pdo->prepare("UPDATE orders SET status = 'paid', paid_at = NOW() WHERE id = ?")->execute([$orderId]);
            $pdo->prepare('INSERT INTO payments (order_id, provider, provider_ref, method, amount_satang, status, raw_response) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$orderId, $provider, $ref, $method, $o['total_satang'], 'successful', $raw]);

            $max = (int) $GLOBALS['config']['shop']['max_downloads'];
            $ent = $pdo->prepare('INSERT IGNORE INTO entitlements (user_id, product_id, order_item_id, max_downloads) VALUES (?, ?, ?, ?)');
            $cnt = $pdo->prepare('UPDATE products SET sales_count = sales_count + 1 WHERE id = ?');
            foreach (self::orderItems($orderId) as $it) {
                $ent->execute([$o['buyer_id'], $it['product_id'], $it['id'], $max]);
                $cnt->execute([$it['product_id']]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        Notify::orderPaid($orderId);   // หลัง commit เท่านั้น: ห้ามส่งใบเสร็จถ้าการบันทึกล้มเหลว
        return true;
    }

    /**
     * บันทึกการคืนเงินคำสั่งซื้อ (แอดมินคืนเงินจริงแล้ว: บัตรคืนที่ Opn Dashboard, พร้อมเพย์โอนคืนเอง)
     * ยกเลิกสิทธิ์ดาวน์โหลด และรายการขายจะไม่เข้ารอบโอนให้ผู้ขาย
     * ทำไม่ได้ถ้ารายการใดอยู่ในรอบโอนแล้ว (ต้องตั้ง "โอนไม่สำเร็จ" หรือเรียกเงินคืนจากผู้ขายก่อน)
     * @return string|null ข้อความผิดพลาด หรือ null ถ้าสำเร็จ
     */
    public static function refundOrder(int $orderId): ?string
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $st->execute([$orderId]);
            $o = $st->fetch();
            if (!$o || $o['status'] !== 'paid') {
                $pdo->rollBack();
                return 'คำสั่งซื้อนี้ไม่ได้อยู่ในสถานะชำระแล้ว';
            }
            $st = $pdo->prepare('SELECT COUNT(*) FROM payout_items pi JOIN order_items oi ON oi.id = pi.order_item_id WHERE oi.order_id = ?');
            $st->execute([$orderId]);
            if ((int) $st->fetchColumn() > 0) {
                $pdo->rollBack();
                return 'มีรายการในคำสั่งซื้อนี้อยู่ในรอบโอนให้ผู้ขายแล้ว';
            }
            $pdo->prepare("UPDATE orders SET status = 'refunded' WHERE id = ?")->execute([$orderId]);
            $pdo->prepare("UPDATE payments SET status = 'refunded' WHERE order_id = ? AND status = 'successful'")->execute([$orderId]);
            $pdo->prepare('DELETE e FROM entitlements e JOIN order_items oi ON oi.id = e.order_item_id WHERE oi.order_id = ?')->execute([$orderId]);
            // ลูกค้าจ่ายซ้ำสองคำสั่งซื้อแล้วคืนเงินอันแรก: ยังต้องได้ไฟล์จากอันที่เหลือ
            $pdo->prepare("INSERT IGNORE INTO entitlements (user_id, product_id, order_item_id, max_downloads)
                    SELECT o.buyer_id, oi.product_id, oi.id, ? FROM order_items oi JOIN orders o ON o.id = oi.order_id
                    WHERE o.buyer_id = ? AND o.status = 'paid' AND oi.product_id IN (SELECT r.product_id FROM order_items r WHERE r.order_id = ?) ORDER BY oi.id")
                ->execute([(int) $GLOBALS['config']['shop']['max_downloads'], $o['buyer_id'], $orderId]);
            $pdo->prepare('UPDATE products p JOIN order_items oi ON oi.product_id = p.id SET p.sales_count = GREATEST(p.sales_count - 1, 0) WHERE oi.order_id = ?')
                ->execute([$orderId]);
            $pdo->commit();
            return null;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function cancelOrder(int $orderId, int $buyerId): void
    {
        self::pdo()->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ? AND buyer_id = ? AND status = 'pending'")->execute([$orderId, $buyerId]);
    }

    // ---------------- สิทธิ์ดาวน์โหลด ----------------
    public static function owns(int $userId, int $productId): bool
    {
        $st = self::pdo()->prepare('SELECT 1 FROM entitlements WHERE user_id = ? AND product_id = ?');
        $st->execute([$userId, $productId]);
        return (bool) $st->fetchColumn();
    }

    public static function purchases(int $userId): array
    {
        $st = self::pdo()->prepare('SELECT e.*, p.title, p.slug, p.file_types, p.license_type, u.display_name AS seller_name, o.order_no, o.paid_at,
                (SELECT url FROM product_images i WHERE i.product_id = p.id ORDER BY sort_order, id LIMIT 1) AS cover,
                (SELECT approved_at FROM product_files f WHERE f.product_id = p.id AND f.approved_at IS NOT NULL AND f.scan_status <> \'infected\' ORDER BY version DESC LIMIT 1) AS file_at,
                (SELECT file_name FROM product_files f WHERE f.product_id = p.id AND f.approved_at IS NOT NULL AND f.scan_status <> \'infected\' ORDER BY version DESC LIMIT 1) AS file_name
            FROM entitlements e JOIN products p ON p.id = e.product_id JOIN users u ON u.id = p.seller_id
            JOIN order_items oi ON oi.id = e.order_item_id JOIN orders o ON o.id = oi.order_id
            WHERE e.user_id = ? ORDER BY o.paid_at DESC');
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function pendingOrders(int $userId): array
    {
        $st = self::pdo()->prepare("SELECT * FROM orders WHERE buyer_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 20");
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    /** คำสั่งซื้อที่ยังรอชำระและมีไฟล์ใดไฟล์หนึ่งในนี้ (ไม่นับไฟล์ฟรี) ใช้กันการสั่งและจ่ายซ้ำ */
    public static function openOrderWith(int $userId, array $productIds): ?array
    {
        if (!$productIds) return null;
        $in = implode(',', array_fill(0, count($productIds), '?'));
        $st = self::pdo()->prepare("SELECT o.* FROM orders o JOIN order_items oi ON oi.order_id = o.id
            WHERE o.buyer_id = ? AND o.status = 'pending' AND oi.price_satang > 0 AND oi.product_id IN ($in) ORDER BY o.id DESC LIMIT 1");
        $st->execute([$userId, ...$productIds]);
        return $st->fetch() ?: null;
    }

    /**
     * รายการที่ลูกค้าจ่ายเงินทั้งที่มีไฟล์นั้นจากคำสั่งซื้ออื่นอยู่แล้ว (เช่นเปิด QR ค้างไว้สองคำสั่งซื้อ)
     * ใช้แจ้งแอดมินให้คืนเงิน และพักเงินผู้ขายระหว่างนั้น (ดู Payouts)
     */
    public static function repeatPurchases(?int $sellerId = null): array
    {
        $st = self::pdo()->prepare("SELECT oi.id, oi.order_id, oi.seller_id, oi.seller_net_satang, o.order_no, o.total_satang, o.paid_at, p.title, u.email,
                (SELECT COUNT(*) FROM order_items x WHERE x.order_id = o.id) AS order_size,
                (SELECT pm.method FROM payments pm WHERE pm.order_id = o.id AND pm.status = 'successful' LIMIT 1) AS method,
                EXISTS (SELECT 1 FROM payout_items pi JOIN order_items y ON y.id = pi.order_item_id WHERE y.order_id = o.id) AS order_in_payout,
                EXISTS (SELECT 1 FROM payout_items pi WHERE pi.order_item_id = oi.id) AS in_payout
            FROM orders o JOIN order_items oi ON oi.order_id = o.id
            JOIN entitlements e ON e.user_id = o.buyer_id AND e.product_id = oi.product_id AND e.order_item_id <> oi.id
            JOIN products p ON p.id = oi.product_id JOIN users u ON u.id = o.buyer_id
            WHERE o.status = 'paid' AND oi.price_satang > 0" . ($sellerId !== null ? ' AND oi.seller_id = ?' : '') . ' ORDER BY o.paid_at DESC, oi.id DESC');
        $st->execute($sellerId !== null ? [$sellerId] : []);
        return $st->fetchAll();
    }

    /** ใช้สิทธิ์ดาวน์โหลด 1 ครั้ง (ตรวจจำนวนครั้งแบบ atomic) */
    public static function consumeDownload(int $userId, int $productId): bool
    {
        $st = self::pdo()->prepare('UPDATE entitlements SET download_count = download_count + 1, last_download = NOW()
            WHERE user_id = ? AND product_id = ? AND download_count < max_downloads');
        $st->execute([$userId, $productId]);
        return $st->rowCount() === 1;
    }

    // ---------------- รีวิว ----------------
    public static function reviews(int $productId): array
    {
        $st = self::pdo()->prepare('SELECT r.rating, r.comment, r.created_at, u.display_name FROM reviews r JOIN users u ON u.id = r.user_id
            WHERE r.product_id = ? ORDER BY r.created_at DESC LIMIT 50');
        $st->execute([$productId]);
        return $st->fetchAll();
    }

    public static function hasReviewed(int $userId, int $productId): bool
    {
        $st = self::pdo()->prepare('SELECT 1 FROM reviews WHERE user_id = ? AND product_id = ?');
        $st->execute([$userId, $productId]);
        return (bool) $st->fetchColumn();
    }

    public static function addReview(int $userId, int $productId, int $rating, string $comment): void
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO reviews (user_id, product_id, rating, comment) VALUES (?, ?, ?, ?)')
                ->execute([$userId, $productId, $rating, $comment !== '' ? $comment : null]);
            $pdo->prepare('UPDATE products p SET rating_avg = (SELECT COALESCE(AVG(rating), 0) FROM reviews WHERE product_id = p.id),
                rating_count = (SELECT COUNT(*) FROM reviews WHERE product_id = p.id) WHERE p.id = ?')->execute([$productId]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    // ---------------- แอดมิน ----------------
    public static function pendingProducts(): array
    {
        return self::pdo()->query("SELECT p.*, u.display_name AS seller_name, u.email AS seller_email, c.name AS category_name,
                s.legal_name, s.verified AS seller_verified
            FROM products p JOIN users u ON u.id = p.seller_id LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN seller_accounts s ON s.user_id = p.seller_id
            WHERE p.status = 'pending' ORDER BY p.submitted_at")->fetchAll();
    }

    /**
     * คืน true ถ้าสถานะเปลี่ยนจริง (กันแจ้งเตือนซ้ำเมื่อกดซ้ำ)
     * สแกนไฟล์ที่ยังไม่ได้สแกนอีกรอบก่อน (เผื่อ ClamAV เพิ่งติดตั้ง/อัปเดต) — พบมัลแวร์หรือไฟล์หายจากเครื่อง → ไม่อนุมัติ
     * ไม่ตั้งสถานะ "ปกติ" ให้เองถ้าไม่ได้สแกนจริง
     * $fileId = ไฟล์ที่ผู้ตรวจเห็นบนหน้าจอ ถ้าผู้ขายเปลี่ยนไฟล์หลังจากนั้น → ไม่อนุมัติ
     */
    public static function approve(int $productId, ?int $actorId = null, ?int $fileId = null): bool
    {
        $pdo = self::pdo();
        Scanner::scanPending($productId);
        if (Scanner::hasInfected($productId)) return false;
        $pdo->beginTransaction();
        try {
            // ล็อกสินค้าก่อนอ่านไฟล์ ให้ saveProduct ที่กำลังเพิ่มเวอร์ชันใหม่ต้องรอ
            $st = $pdo->prepare('SELECT status FROM products WHERE id = ? FOR UPDATE');
            $st->execute([$productId]);
            $status = $st->fetchColumn();
            $file = self::newestFile($productId);
            if ($status !== 'pending' || !self::onDisk($file) || ($fileId !== null && $fileId !== (int) $file['id'])) { $pdo->rollBack(); return false; }
            $pdo->prepare("UPDATE products SET status = 'approved', reject_reason = NULL, approved_at = COALESCE(approved_at, NOW()) WHERE id = ?")->execute([$productId]);
            $pdo->prepare('UPDATE product_files SET approved_at = COALESCE(approved_at, NOW()) WHERE id = ?')->execute([$file['id']]);
            self::logEvent($productId, $actorId, 'approve', 'pending', 'approved');
            $pdo->commit();
            return true;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }

    /** ไม่มีไฟล์ที่ผู้ซื้อดาวน์โหลดได้ (ยังไม่มีเวอร์ชันที่ผ่านการตรวจ หรือไฟล์หายจากเครื่อง) */
    public static function fileMissing(int $productId): bool
    {
        return !self::onDisk(self::currentFile($productId));
    }

    public static function onDisk(?array $file): bool
    {
        if (!$file) return false;
        try { Uploads::absolutePath($file['storage_path']); return true; } catch (RuntimeException) { return false; }
    }

    /**
     * รายการที่ลูกค้าจ่ายเงินแล้ว ยังไม่เคยดาวน์โหลด และไฟล์หาย
     * ใช้แจ้งแอดมิน และพักเงินผู้ขายจนกว่าไฟล์จะกลับมาหรือไฟล์ใหม่ผ่านการตรวจ (ดู Payouts)
     */
    public static function undelivered(?int $sellerId = null): array
    {
        $st = self::pdo()->prepare("SELECT oi.id, oi.product_id, oi.seller_id, oi.seller_net_satang, o.order_no, o.paid_at, p.title, u.email,
                EXISTS (SELECT 1 FROM payout_items pi WHERE pi.order_item_id = oi.id) AS in_payout
            FROM entitlements e JOIN orders o ON o.buyer_id = e.user_id AND o.status = 'paid'
            JOIN order_items oi ON oi.order_id = o.id AND oi.product_id = e.product_id
            JOIN products p ON p.id = oi.product_id JOIN users u ON u.id = o.buyer_id
            WHERE e.download_count = 0 AND oi.price_satang > 0" . ($sellerId !== null ? ' AND oi.seller_id = ?' : '') . ' ORDER BY o.paid_at DESC, oi.id DESC');
        $st->execute($sellerId !== null ? [$sellerId] : []);
        $missing = [];
        return array_values(array_filter($st->fetchAll(), function ($r) use (&$missing) {
            return $missing[$r['product_id']] ??= self::fileMissing((int) $r['product_id']);
        }));
    }

    /** ข้อความหลังชำระเงินสำเร็จ: ไม่บอกให้ดาวน์โหลดถ้าไฟล์หาย และบอกถ้าจ่ายซ้ำ */
    public static function flashPaid(int $orderId): void
    {
        $missing = array_filter(self::orderItems($orderId), fn($it) => self::fileMissing((int) $it['product_id']));
        if (in_array($orderId, array_map('intval', array_column(self::repeatPurchases(), 'order_id')), true)) {
            flash('warn', 'ได้รับเงินแล้ว แต่คุณมีไฟล์ในคำสั่งซื้อนี้อยู่ก่อนแล้ว ทีมงานจะติดต่อเรื่องคืนเงิน');
        } elseif ($missing) flash('warn', 'ได้รับเงินแล้ว แต่บางไฟล์ยังดาวน์โหลดไม่ได้ชั่วคราว ทีมงานได้รับแจ้งแล้ว');
        else flash('success', 'ชำระเงินสำเร็จ ดาวน์โหลดไฟล์ได้เลย');
    }

    public static function reject(int $productId, string $reason, ?int $actorId = null): bool
    {
        $st = self::pdo()->prepare("UPDATE products SET status = 'rejected', reject_reason = ? WHERE id = ? AND status = 'pending'");
        $st->execute([$reason, $productId]);
        if ($st->rowCount() !== 1) return false;
        self::logEvent($productId, $actorId, 'reject', 'pending', 'rejected', $reason);
        return true;
    }

    // ---------------- แอดมินจัดการสินค้าทุกสถานะ ----------------
    /** การกระทำของแอดมิน: [ชื่อปุ่ม, สถานะที่ทำได้, สถานะใหม่, ต้องใส่เหตุผล] */
    public const ADMIN_ACTIONS = [
        'suspend'   => ['ระงับการขาย', ['approved', 'hidden', 'pending'], 'suspended', true],
        'send_back' => ['ตีกลับให้แก้ไข', ['approved', 'hidden', 'pending', 'suspended'], 'rejected', true],
        'reinstate' => ['เปิดขายอีกครั้ง', ['suspended', 'hidden'], 'approved', false],
    ];
    public const EVENT_LABELS = [
        'submit' => 'ส่งตรวจ', 'approve' => 'อนุมัติ', 'reject' => 'ไม่อนุมัติ', 'suspend' => 'ระงับการขาย', 'send_back' => 'ตีกลับให้แก้ไข',
        'reinstate' => 'เปิดขายอีกครั้ง', 'hide' => 'ผู้ขายซ่อน', 'show' => 'ผู้ขายแสดง', 'edit' => 'แก้ไขข้อมูล', 'create' => 'สร้างสินค้า',
    ];

    /** การกระทำที่แอดมินทำได้กับสินค้าสถานะนี้ */
    public static function adminActionsFor(string $status): array
    {
        return array_keys(array_filter(self::ADMIN_ACTIONS, fn($a) => in_array($status, $a[1], true)));
    }

    /**
     * แอดมินเปลี่ยนสถานะสินค้า คืน null ถ้าสำเร็จ หรือข้อความผิดพลาด
     * ล็อกแถวไว้กันกดพร้อมกันสองคน และบันทึกประวัติทุกครั้ง
     */
    public static function adminModerate(int $productId, int $adminId, string $action, string $reason = ''): ?string
    {
        if (!isset(self::ADMIN_ACTIONS[$action])) return 'ไม่รู้จักคำสั่งนี้';
        [$label, $from, $to, $needReason] = self::ADMIN_ACTIONS[$action];
        $reason = trim(preg_replace('/\s+/u', ' ', $reason));
        if ($needReason && mb_strlen($reason) < 5) return 'กรุณาระบุเหตุผลอย่างน้อย 5 ตัวอักษร (ผู้ขายจะเห็นเหตุผลนี้)';
        if (mb_strlen($reason) > 500) return 'เหตุผลไม่เกิน 500 ตัวอักษร';
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT status FROM products WHERE id = ? FOR UPDATE');
            $st->execute([$productId]);
            $cur = $st->fetchColumn();
            if ($cur === false) { $pdo->rollBack(); return 'ไม่พบสินค้า'; }
            if (!in_array($cur, $from, true)) {
                $pdo->rollBack();
                return '“' . $label . '” ใช้กับสินค้าสถานะ “' . (self::STATUS_LABELS[$cur] ?? $cur) . '” ไม่ได้';
            }
            if ($to === 'approved' && self::fileMissing($productId)) { $pdo->rollBack(); return 'สินค้านี้ไม่มีไฟล์ที่ใช้ได้ เปิดขายไม่ได้'; }
            if ($to === 'approved' && !self::newestFile($productId)['approved_at']) { $pdo->rollBack(); return 'ไฟล์ล่าสุดยังไม่ผ่านการตรวจ เปิดขายไม่ได้ กรุณาตีกลับให้ผู้ขายส่งตรวจใหม่'; }
            $pdo->prepare('UPDATE products SET status = ?, reject_reason = ?, approved_at = IF(? = \'approved\', COALESCE(approved_at, NOW()), approved_at) WHERE id = ?')
                ->execute([$to, $needReason ? $reason : null, $to, $productId]);
            self::logEvent($productId, $adminId, $action, (string) $cur, $to, $reason !== '' ? $reason : null);
            $pdo->commit();
            return null;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }

    public static function logEvent(int $productId, ?int $actorId, string $action, ?string $from, ?string $to, ?string $note = null): void
    {
        $role = null;
        if ($actorId) {
            $st = self::pdo()->prepare('SELECT role FROM users WHERE id = ?');
            $st->execute([$actorId]);
            $role = ($r = $st->fetchColumn()) === 'admin' ? 'admin' : ($r ? 'seller' : null);
        }
        self::pdo()->prepare('INSERT INTO product_events (product_id, actor_id, actor_role, action, from_status, to_status, note) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$productId, $actorId, $role, $action, $from, $to, $note !== null ? mb_substr($note, 0, 500) : null]);
    }

    public static function events(int $productId): array
    {
        $st = self::pdo()->prepare('SELECT e.*, u.display_name actor_name FROM product_events e LEFT JOIN users u ON u.id = e.actor_id
            WHERE e.product_id = ? ORDER BY e.id DESC');
        $st->execute([$productId]);
        return $st->fetchAll();
    }
}
