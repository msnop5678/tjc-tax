<?php
// ทดสอบแอดมินจัดการสินค้า: ระงับ / ตีกลับ / เปิดขาย, อีเมลแจ้งผู้ขาย, ประวัติสถานะ, หน้ารายละเอียด, ไฟล์ทุกเวอร์ชัน, ตัวกรอง และการเรียงลำดับ
// รัน: php tests/shop/products-admin-e2e.php  (ต้องเปิด Apache + MySQL)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$mark = outbox_mark();
$testUsers = [];
$tmpFiles = [];
$register = function (Client $c, string $email, string $name) use ($pdo, &$testUsers): int {
    $c->get('register.php');
    test_register($c, ['display_name' => $name, 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    return $id;
};
// สร้างสินค้า + ไฟล์จริงในที่เก็บไฟล์ (เวอร์ชันละไฟล์)
$makeProduct = function (int $sellerId, string $title, int $priceBaht, array $versions, string $status = 'approved') use ($pdo, $stamp, &$tmpFiles): int {
    static $n = 0;
    $n++;
    $pdo->prepare("INSERT INTO products (seller_id, category_id, title, slug, description, price_satang, status, approved_at) VALUES (?, 1, ?, ?, 'ทดสอบระบบจัดการสินค้าของแอดมิน', ?, ?, NOW())")
        ->execute([$sellerId, $title, "padm-test-$stamp-$n", $priceBaht * 100, $status]);
    $pid = (int) $pdo->lastInsertId();
    foreach ($versions as $v => $content) {
        $tmp = tempnam(sys_get_temp_dir(), 'padm');
        file_put_contents($tmp, $content);
        $tmpFiles[] = $tmp;
        [$f, $err] = Uploads::storeProductFile(['name' => "data-v$v.csv", 'tmp_name' => $tmp, 'size' => strlen($content), 'error' => UPLOAD_ERR_OK]);
        if ($err) throw new RuntimeException($err);
        $pdo->prepare("INSERT INTO product_files (product_id, storage_path, file_name, size_bytes, mime, sha256, version, scan_status, approved_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'clean', NOW())")
            ->execute([$pid, $f['storage_path'], $f['file_name'], $f['size_bytes'], $f['mime'], $f['sha256'], $v]);
    }
    return $pid;
};
$status = fn(int $pid) => (string) $pdo->query("SELECT status FROM products WHERE id = $pid")->fetchColumn();
$outbox = function (string $email, string $tpl) use ($pdo, $mark): array {
    $st = $pdo->prepare('SELECT * FROM email_outbox WHERE id > ? AND to_email = ? AND template = ? ORDER BY id');
    $st->execute([$mark, $email, $tpl]);
    return $st->fetchAll();
};
$flash = fn(Client $c) => preg_match('/class="alert alert-(\w+)"[^>]*>(.*?)<\/div>/s', $c->body, $m) ? $m[1] . ': ' . trim(strip_tags($m[2])) : '';

try {
    echo "เตรียมข้อมูล\n";
    $seller = new Client();
    $sEmail = "padm-s$stamp@example.com";
    $sid = $register($seller, $sEmail, 'ผู้ขายทดสอบจัดการสินค้า');
    test_make_provider($sid);
    $admin = new Client();
    $aid = $register($admin, "padm-a$stamp@example.com", 'แอดมินทดสอบสินค้า');
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $aid");
    $buyer = new Client();
    $bid = $register($buyer, "padm-b$stamp@example.com", 'ผู้ซื้อทดสอบสินค้า');
    $title = "ไฟล์ทดสอบแอดมิน $stamp";
    $pid = $makeProduct($sid, $title, 199, [1 => "a,b\n1,2\n", 2 => "a,b,c\n1,2,3\n"]);
    $freeId = $makeProduct($sid, "ไฟล์ฟรีทดสอบแอดมิน $stamp", 0, [1 => "x\n1\n"]);
    $o = Shop::createOrder($bid, [Shop::find($pid)], ['name' => '', 'tax_id' => '', 'address' => '']);
    Shop::markPaid((int) $o['id'], 'mock', 'padm-' . $o['id'], 'mock', null);

    echo "สิทธิ์\n";
    $seller->get('admin/product.php?id=' . $pid);
    check('ผู้ใช้ทั่วไปเปิดหน้าสินค้าของแอดมินไม่ได้ (404)', $seller->status === 404, (string) $seller->status);
    $seller->get('admin/products.php');
    $seller->post('admin/product.php', ['id' => $pid, 'action' => 'suspend', 'reason' => 'ทดสอบสิทธิ์']);
    check('ผู้ใช้ทั่วไปสั่งระงับสินค้าไม่ได้', $seller->status === 404 && $status($pid) === 'approved');

    echo "หน้ารายละเอียด\n";
    $admin->get('admin/product.php?id=' . $pid);
    check('หน้ารายละเอียดโหลดได้', $admin->status === 200 && noPhpErrors($admin) && str_contains($admin->body, e($title)));
    check('แสดงไฟล์ครบ 2 เวอร์ชัน พร้อมลิงก์ดาวน์โหลด', str_contains($admin->body, 'data-v1.csv') && str_contains($admin->body, 'data-v2.csv')
        && substr_count($admin->body, 'download.php?product=' . $pid . '&amp;file=') === 2);
    check('แสดงผู้ซื้อ', str_contains($admin->body, 'ผู้ซื้อทดสอบสินค้า') && str_contains($admin->body, e($o['order_no'])));
    check('ยอดขาย 199 บาท', (bool) preg_match('/ขายได้ \(บาท\)<\/span><span class="ds-num">199</', $admin->body));
    check('เมนูซ้ายไฮไลต์ "สินค้าทั้งหมด"', (bool) preg_match('/class="active"[^>]*>\s*<svg[^>]*>.*?<\/svg>สินค้าทั้งหมด/s', $admin->body));
    $v1 = (int) $pdo->query("SELECT id FROM product_files WHERE product_id = $pid AND version = 1")->fetchColumn();
    $admin->get("download.php?product=$pid&file=$v1");
    check('แอดมินดาวน์โหลดไฟล์เวอร์ชันเก่าได้', $admin->status === 200 && $admin->body === "a,b\n1,2\n");
    $admin->get("download.php?product=$pid");
    check('ไม่ระบุเวอร์ชัน = ไฟล์ล่าสุด', $admin->body === "a,b,c\n1,2,3\n");
    $buyer->get("download.php?product=$pid&file=$v1");
    check('ผู้ซื้อเลือกเวอร์ชันเก่าไม่ได้ (ได้ไฟล์ล่าสุดเสมอ)', $buyer->status === 200 && $buyer->body === "a,b,c\n1,2,3\n");

    echo "ระงับการขาย\n";
    $admin->get('admin/product.php?id=' . $pid)->post('admin/product.php', ['id' => $pid, 'action' => 'suspend', 'reason' => ' ab ']);
    check('เหตุผลสั้นเกิน → ไม่ระงับ', $status($pid) === 'approved');
    $admin->get('admin/product.php?id=' . $pid);
    check('แจ้งให้ใส่เหตุผล', str_contains($flash($admin), 'อย่างน้อย 5 ตัวอักษร'), $flash($admin));
    $back = url('admin/products.php') . '?status=approved';
    $admin->post('admin/product.php', ['id' => $pid, 'action' => 'suspend', 'reason' => "มีผู้ร้องเรียน\n  ละเมิดลิขสิทธิ์", 'back' => $back]);
    check('ระงับได้ และกลับไปหน้าที่กดมา', $status($pid) === 'suspended' && $admin->status === 302 && $admin->location === $back, (string) $admin->location);
    check('เก็บเหตุผล (รวมช่องว่าง)', $pdo->query("SELECT reject_reason FROM products WHERE id = $pid")->fetchColumn() === 'มีผู้ร้องเรียน ละเมิดลิขสิทธิ์');
    check('ผู้ขายได้อีเมลแจ้งระงับ', count($outbox($sEmail, 'product_moderated')) === 1 && str_contains($outbox($sEmail, 'product_moderated')[0]['subject'], 'ระงับ'));
    $admin->get('admin/products.php')->post('admin/product.php', ['id' => $pid, 'action' => 'suspend', 'reason' => 'กดซ้ำอีกรอบ']);
    check('ระงับซ้ำ → แจ้งว่าทำไม่ได้ ไม่ส่งอีเมลซ้ำ', count($outbox($sEmail, 'product_moderated')) === 1);
    $guest = new Client();
    $guest->get('product.php?slug=' . rawurlencode((string) $pdo->query("SELECT slug FROM products WHERE id = $pid")->fetchColumn()));
    check('คนทั่วไปไม่เห็นสินค้าที่ถูกระงับ', $guest->status === 404, (string) $guest->status);
    $buyer->get("download.php?product=$pid");
    check('ผู้ที่ซื้อแล้วยังดาวน์โหลดได้', $buyer->status === 200 && $buyer->body === "a,b,c\n1,2,3\n");

    echo "ผู้ขายแก้สินค้าที่ถูกระงับไม่ได้\n";
    $seller->get('account/products.php');
    check('ผู้ขายเห็นสถานะ "ระงับโดยผู้ดูแล" และเหตุผล', str_contains($seller->body, 'ระงับโดยผู้ดูแล') && str_contains($seller->body, 'ละเมิดลิขสิทธิ์'));
    check('ไม่มีปุ่มแก้ไขสำหรับสินค้าที่ถูกระงับ', !str_contains($seller->body, 'product-edit.php?id=' . $pid . '"'));
    $seller->post('account/products.php', ['product_id' => $pid, 'action' => 'show']);
    check('ผู้ขายกด "แสดง" เพื่อปลดระงับเองไม่ได้', $status($pid) === 'suspended');
    $seller->get('account/product-edit.php?id=' . $pid);
    check('หน้าแก้ไขแจ้งว่าถูกระงับ', str_contains($seller->body, 'ระงับโดยผู้ดูแลระบบ'));
    $seller->post('account/product-edit.php?id=' . $pid, ['id' => $pid, 'title' => 'แก้ชื่อเพื่อหลบการระงับ', 'category_id' => 1, 'description' => str_repeat('ทดสอบ ', 10), 'price' => '199', 'license_type' => 'single_business', 'action' => 'submit']);
    check('ส่งฟอร์มแก้ไขเองไม่ได้', $status($pid) === 'suspended' && $pdo->query("SELECT title FROM products WHERE id = $pid")->fetchColumn() === $title);

    echo "เปิดขายอีกครั้ง / ตีกลับ\n";
    $admin->get('admin/product.php?id=' . $pid);
    check('หน้ารายละเอียดมีปุ่มเปิดขายและตีกลับ (ไม่มีปุ่มระงับ)', str_contains($admin->body, 'value="reinstate"') && str_contains($admin->body, 'value="send_back"') && !str_contains($admin->body, 'value="suspend"'));
    $admin->post('admin/product.php', ['id' => $pid, 'action' => 'reinstate']);
    check('เปิดขายอีกครั้งได้ (ไม่ต้องใส่เหตุผล) และล้างเหตุผลเดิม', $status($pid) === 'approved' && $pdo->query("SELECT reject_reason FROM products WHERE id = $pid")->fetchColumn() === null);
    check('ผู้ขายได้อีเมลแจ้งเปิดขาย', count($outbox($sEmail, 'product_moderated')) === 2);
    $admin->get('admin/products.php')->post('admin/product.php', ['id' => $pid, 'action' => 'send_back', 'reason' => 'รูปตัวอย่างไม่ตรงกับไฟล์จริง']);
    check('ตีกลับให้แก้ได้ → สถานะไม่ผ่านการตรวจ', $status($pid) === 'rejected');
    $seller->get('account/product-edit.php?id=' . $pid);
    check('ผู้ขายเข้าแก้ไขสินค้าที่ถูกตีกลับได้', $seller->status === 200 && str_contains($seller->body, 'รูปตัวอย่างไม่ตรงกับไฟล์จริง') && !str_contains($seller->body, 'จึงแก้ไขหรือส่งตรวจไม่ได้'), $seller->status . ' ' . $flash($seller) . ' ' . (str_contains($seller->body, 'รูปตัวอย่างไม่ตรง') ? 'hasReason' : 'noReason'));
    $admin->get('admin/products.php')->post('admin/product.php', ['id' => $pid, 'action' => 'reinstate']);
    check('สินค้าที่ตีกลับ → เปิดขายตรง ๆ ไม่ได้ (ต้องให้ผู้ขายส่งตรวจใหม่)', $status($pid) === 'rejected');
    $admin->get('admin/products.php')->post('admin/product.php', ['id' => $pid, 'action' => 'hack']);
    check('คำสั่งที่ไม่รู้จัก → ไม่เปลี่ยนสถานะ', $status($pid) === 'rejected');
    $admin->post('admin/product.php', ['id' => $pid, 'action' => 'suspend', 'reason' => 'ไม่มี token'], false);
    check('ไม่มี CSRF token → 403', $admin->status === 403);
    $admin->get('admin/products.php')->post('admin/product.php', ['id' => $pid, 'action' => 'reinstate', 'back' => 'https://evil.example.com/']);
    check('ลิงก์กลับไปเว็บอื่นไม่ได้', !str_contains((string) $admin->location, 'evil'), (string) $admin->location);

    echo "ประวัติสถานะ\n";
    $ev = $pdo->query("SELECT action, from_status, to_status, actor_id, actor_role FROM product_events WHERE product_id = $pid ORDER BY id")->fetchAll();
    check('บันทึกประวัติครบ 3 ครั้ง (ระงับ → เปิดขาย → ตีกลับ)', array_column($ev, 'action') === ['suspend', 'reinstate', 'send_back'], implode(',', array_column($ev, 'action')));
    check('ประวัติบันทึกผู้ทำและสถานะก่อน/หลัง', (int) $ev[0]['actor_id'] === $aid && $ev[0]['actor_role'] === 'admin' && $ev[0]['from_status'] === 'approved' && $ev[0]['to_status'] === 'suspended');
    $admin->get('admin/product.php?id=' . $pid);
    check('หน้ารายละเอียดแสดงประวัติพร้อมเหตุผล', str_contains($admin->body, 'ประวัติการเปลี่ยนสถานะ') && str_contains($admin->body, 'มีผู้ร้องเรียน ละเมิดลิขสิทธิ์') && str_contains($admin->body, 'แอดมินทดสอบสินค้า'));
    $pdo->exec("UPDATE products SET status = 'approved' WHERE id = $freeId");
    $seller->get('account/products.php')->post('account/products.php', ['product_id' => $freeId, 'action' => 'hide']);
    check('ผู้ขายซ่อนสินค้าเอง → บันทึกประวัติ', $pdo->query("SELECT action FROM product_events WHERE product_id = $freeId ORDER BY id DESC LIMIT 1")->fetchColumn() === 'hide');
    $admin->get('admin/products.php')->post('admin/product.php', ['id' => $freeId, 'action' => 'reinstate']);
    check('แอดมินเปิดขายสินค้าที่ผู้ขายซ่อนไว้ได้', $status($freeId) === 'approved');

    echo "ตัวกรองและการเรียงลำดับ\n";
    $q = rawurlencode("ทดสอบแอดมิน $stamp");
    $admin->get("admin/products.php?q=$q");
    check('ค้นหาเจอ 2 รายการ และมีปุ่มจัดการ', noPhpErrors($admin) && substr_count($admin->body, 'class="pa-menu"') === 2, $admin->status . ' n=' . substr_count($admin->body, 'class="pa-menu"') . ' ' . (preg_match('/(Warning|Fatal error|Deprecated|Notice|Uncaught)\b.{0,200}/s', $admin->body, $mm) ? strip_tags($mm[0]) : ''));
    $admin->get("admin/products.php?q=$q&price=free");
    check('กรองเฉพาะของฟรี', substr_count($admin->body, 'class="pa-menu"') === 1 && str_contains($admin->body, 'admin/product.php?id=' . $freeId . '"'));
    $admin->get("admin/products.php?q=$q&price=paid");
    check('กรองเฉพาะเสียเงิน', substr_count($admin->body, 'class="pa-menu"') === 1 && str_contains($admin->body, 'admin/product.php?id=' . $pid . '"'));
    $admin->get("admin/products.php?q=$q&owner=web");
    check('กรองสินค้าของเว็บ (ของผู้ขายไม่ขึ้น)', !str_contains($admin->body, 'class="pa-menu"'));
    $admin->get("admin/products.php?q=$q&owner=seller&status=rejected");
    check('กรองผู้ขาย + สถานะ', substr_count($admin->body, 'class="pa-menu"') === 1 && str_contains($admin->body, 'ไม่ผ่านการตรวจ 1'));
    $admin->get("admin/products.php?q=$q&from=2000-01-01&to=2000-12-31");
    check('กรองช่วงวันที่สร้าง (ไม่มีในปี 2000)', str_contains($admin->body, 'ไม่พบสินค้า'));
    $admin->get("admin/products.php?q=$q&from=" . date('Y-m-d') . '&to=' . date('Y-m-d'));
    check('กรองวันนี้เจอทั้ง 2 รายการ', substr_count($admin->body, 'class="pa-menu"') === 2);
    $admin->get("admin/products.php?q=$q&category=999999&price=xx&owner=yy&from=bad&sort=zzz");
    check('ค่าตัวกรองผิด → ไม่พัง และไม่กรอง', $admin->status === 200 && noPhpErrors($admin) && substr_count($admin->body, 'class="pa-menu"') === 2);
    $admin->get("admin/products.php?q=$q&sort=price_desc");
    check('เรียงราคาสูง → ต่ำ', strpos($admin->body, 'admin/product.php?id=' . $pid . '"') < strpos($admin->body, 'admin/product.php?id=' . $freeId . '"'));
    $admin->get("admin/products.php?q=$q&sort=price_asc");
    check('เรียงราคาต่ำ → สูง', strpos($admin->body, 'admin/product.php?id=' . $freeId . '"') < strpos($admin->body, 'admin/product.php?id=' . $pid . '"'));
    $admin->get("admin/products.php?q=$q&sort=revenue");
    check('เรียงตามรายได้ (สินค้าที่ขายได้ขึ้นก่อน)', strpos($admin->body, 'admin/product.php?id=' . $pid . '"') < strpos($admin->body, 'admin/product.php?id=' . $freeId . '"'));
    $admin->get("admin/products.php?q=$pid");
    check('ค้นหาด้วยรหัสสินค้าได้', str_contains($admin->body, 'admin/product.php?id=' . $pid . '"'));
    $admin->get("admin/products.php?q=$q&sort=sales&status=approved");
    check('ลิงก์ชิปสถานะคงตัวกรองอื่นไว้', str_contains($admin->body, 'sort=sales') && str_contains($admin->body, 'q=' . urlencode("ทดสอบแอดมิน $stamp")));

    echo "หน้าสินค้าของฉัน: แบ่งหน้า แท็บ และค้นหา\n";
    $many = new Client();
    $mid = $register($many, "padm-m$stamp@example.com", 'ผู้ขายสินค้าเยอะ');
    test_make_provider($mid);
    $many->get('account/products.php');
    check('ยังไม่มีสินค้า → ไม่มีช่องค้นหาและแท็บ', str_contains($many->body, 'ยังไม่มีสินค้า') && !str_contains($many->body, 'live-search') && noPhpErrors($many));
    $few = $makeProduct($mid, 'รายการเดียว', 100, [], 'approved');
    $many->get('account/products.php');
    check('สินค้าน้อย → ไม่แสดงช่องค้นหา และมีเฉพาะแท็บที่มีสินค้า', (bool) preg_match('/id="live-search"[^>]* hidden>/', $many->body) && str_contains($many->body, 'วางขายแล้ว (1)') && !str_contains($many->body, '(0)') && noPhpErrors($many));
    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$few]);
    $ids = [];
    for ($i = 1; $i <= 45; $i++) $ids[$i] = $makeProduct($mid, "รายการที่ $i " . ($i === 7 ? '100%_พิเศษ' : 'ปกติ'), 100, [], $i <= 5 ? 'draft' : 'approved');
    $shown = function (Client $c): array { preg_match_all('/product-edit\.php\?id=(\d+)"/', $c->body, $m); return array_map('intval', $m[1]); };
    $seen = [];
    foreach ([1, 2, 3] as $n) { $many->get("account/products.php?page=$n"); $seen[$n] = $shown($many); }
    check('45 รายการ → 3 หน้า (20/20/5) ครบและไม่ซ้ำ ใหม่สุดก่อน', array_map('count', $seen) === [1 => 20, 2 => 20, 3 => 5] && array_merge(...$seen) === array_reverse(array_values($ids)) && noPhpErrors($many));
    $many->get('account/products.php?page=99');
    check('เลขหน้าเกิน → หน้าสุดท้าย', $shown($many) === $seen[3]);
    $many->get('account/products.php?status=draft');
    check('แท็บสถานะกรองถูก และจำนวนบนแท็บถูก', count($shown($many)) === 5 && str_contains($many->body, 'ร่าง (5)') && str_contains($many->body, 'วางขายแล้ว (40)') && str_contains($many->body, 'ทั้งหมด (45)') && !str_contains($many->body, 'ซ่อน (0)') && !preg_match('/id="live-search"[^>]* hidden>/', $many->body));
    $many->get('account/products.php?q=' . rawurlencode('100%_'));
    check('ค้นหาชื่อ: % และ _ เป็นตัวอักษรธรรมดา', $shown($many) === [$ids[7]] && str_contains($many->body, 'ทั้งหมด (1)'));
    $many->get('account/products.php?q=' . rawurlencode('<b>ไม่มี'));
    check('ค้นหาไม่พบ → บอกตามจริง ไม่ขึ้นว่ายังไม่มีสินค้า', str_contains($many->body, 'ไม่พบสินค้า') && !str_contains($many->body, 'ยังไม่มีสินค้า') && !str_contains($many->body, '<b>ไม่มี'));
    $many->get('account/products.php?q=' . rawurlencode('ทดสอบแอดมิน'));
    check('ไม่เห็นสินค้าของผู้ขายคนอื่น', $shown($many) === []);
    $many->get('account/products.php?status=approved&page=2');
    $target = $shown($many)[3];
    $many->post('account/products.php?status=approved&page=2', ['product_id' => $target, 'action' => 'hide']);
    check('ซ่อนจากหน้า 2 → กลับหน้า 2 แท็บเดิม', $status($target) === 'hidden' && str_contains((string) $many->location, 'status=approved') && str_contains((string) $many->location, 'page=2'), (string) $many->location);
    $before = $seen[2];
    $many->get('account/products.php?page=2');
    check('ซ่อนแล้วรายการไม่ย้ายหน้า', $shown($many) === $before);
    $net = (int) $pdo->query("SELECT SUM(oi.seller_net_satang) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.seller_id = $sid AND o.status = 'paid'")->fetchColumn();
    $seller->get('account/products.php?q=' . rawurlencode('ไม่มีสินค้านี้'));
    check('รายได้สุทธิรวมทุกสินค้า ไม่เปลี่ยนตามการค้นหา', $net > 0 && str_contains($seller->body, '฿' . number_format($net / 100, 2)));
} finally {
    foreach ($tmpFiles as $t) @unlink($t);
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
}
finish();
