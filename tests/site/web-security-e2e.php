<?php
// ทดสอบ: SQL injection, stored XSS และ session (คุกกี้, เปลี่ยนรหัส session ตอนล็อกอิน, ออกจากระบบ)
// เปิดเว็บเองด้วย php -S (พอร์ต 8090 ต้องว่าง) — สิทธิ์ดูนัดของคนอื่นอยู่ใน payments/consultations-e2e.php
// รัน: php tests/site/web-security-e2e.php
declare(strict_types=1);
define('BASE', 'http://127.0.0.1:8090/');
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$mark = outbox_mark();
$auditMark = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM admin_audit_log')->fetchColumn();
$testUsers = [];

// APP_DEBUG=1: error ของ SQL ต้องโผล่ในหน้า ไม่ถูกซ่อนเป็นหน้า 500 และแอดมินไม่ต้องกรอกรหัสจากอีเมล
$env = ['APP_DEBUG' => '1', 'PAYMENT_PROVIDER' => 'mock', 'SITE_URL' => 'http://127.0.0.1:8090', ...test_server_env(8090)];
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:8090', __DIR__ . '/../app-router.php'], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pp, dirname(__DIR__, 2), $env);
for ($i = 0; $i < 50; $i++) { if (@file_get_contents(BASE . 'index.php') !== false) break; usleep(100000); }

// ข้อความที่จะกลายเป็นสคริปต์ถ้าหน้าใดลืม escape — แต่ละช่องมีชื่อกำกับ จึงรู้ว่าช่องไหนแสดงแล้วจริง
$x = fn(string $field) => "xq$stamp$field\"'><script>alert(1)</script>";
$user = function (string $who, string $role) use ($pdo, $stamp, $x, &$testUsers): array {
    $email = "websec-$who$stamp@example.com";
    $id = Auth::register($email, 'password123', $x($who), $role);
    $testUsers[] = $id;
    test_verify_email($email);
    $c = new Client();
    $c->get('login.php')->post('login.php', ['email' => $email, 'password' => 'password123']);
    return [$c, $id, $email];
};
$insert = function (string $table, array $row) use ($pdo): int {
    $pdo->prepare("INSERT INTO $table (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
    return (int) $pdo->lastInsertId();
};

try {
    [$cust, $custId, $custEmail] = $user('cust', 'buyer');
    [$prov, $provId] = $user('prov', 'accountant');
    [$admin, $adminId] = $user('adm', 'admin');
    test_make_provider($provId);
    check('เตรียมบัญชีทดสอบและเข้าสู่ระบบได้', $cust->get('account/')->status === 200 && $prov->get('account/')->status === 200 && $admin->get('admin/')->status === 200);

    // ใส่ลงฐานข้อมูลตรง ๆ: ทดสอบว่าทุกหน้า escape ตอนแสดง แม้ข้อมูลเข้ามาทางอื่นที่ไม่ใช่ฟอร์ม
    $slug = "websec-$stamp";
    $accId = $insert('accountant_profiles', ['user_id' => $provId, 'office_name' => $x('office'), 'slug' => $slug, 'description' => $x('offdesc'), 'province' => 'กรุงเทพมหานคร',
        'district' => $x('district'), 'address' => $x('address'), 'line_id' => $x('line'), 'is_verified' => 1, 'rating_avg' => 5, 'rating_count' => 1]);
    $offerId = $insert('consultation_offers', ['accountant_id' => $accId, 'is_active' => 1, 'topics' => $x('topics'), 'intro' => $x('intro')]);
    $bookingId = $insert('consultation_bookings', ['offer_id' => $offerId, 'customer_id' => $custId, 'scheduled_at' => date('Y-m-d 10:00:00', strtotime('+3 days')), 'duration_minutes' => 30,
        'price_satang' => 39000, 'topic' => $x('topic'), 'question' => $x('question'), 'provider_note' => $x('note'), 'status' => 'payment_pending']);
    $catId = (int) $pdo->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
    $productId = $insert('products', ['seller_id' => $provId, 'category_id' => $catId, 'title' => $x('title'), 'slug' => $slug, 'description' => $x('prodesc'), 'price_satang' => 10000,
        'file_types' => 'xlsx', 'status' => 'approved', 'approved_at' => date('Y-m-d H:i:s'), 'rating_avg' => 5, 'rating_count' => 1]);
    // ต้องมีไฟล์จริง ไม่อย่างนั้นใส่ตะกร้าไม่ได้ (dev_delete_users ลบไฟล์ให้ตอนจบ)
    $tmpFile = tempnam(sys_get_temp_dir(), 'websec');
    file_put_contents($tmpFile, "a,b\n1,2\n");
    [$pf, $pfErr] = Uploads::storeProductFile(['name' => 'websec.csv', 'tmp_name' => $tmpFile, 'size' => filesize($tmpFile), 'error' => UPLOAD_ERR_OK]);
    unlink($tmpFile);
    if ($pfErr) throw new RuntimeException($pfErr);
    $insert('product_files', ['product_id' => $productId, 'storage_path' => $pf['storage_path'], 'file_name' => $pf['file_name'], 'size_bytes' => $pf['size_bytes'],
        'mime' => $pf['mime'], 'sha256' => $pf['sha256'], 'version' => 1, 'approved_at' => date('Y-m-d H:i:s')]);
    $insert('reviews', ['user_id' => $custId, 'accountant_id' => $accId, 'rating' => 5, 'comment' => $x('accreview')]);
    $insert('reviews', ['user_id' => $custId, 'product_id' => $productId, 'rating' => 5, 'comment' => $x('proreview')]);
    $insert('leads', ['accountant_id' => $accId, 'name' => $x('leadname'), 'message' => $x('leadmsg')]);
    $insert('contact_messages', ['user_id' => $custId, 'name' => $x('cmname'), 'topic' => 'general', 'message' => $x('cmmsg'), 'ip' => '127.0.0.1']);

    echo "Stored XSS: ข้อความจากผู้ใช้แสดงเป็นตัวอักษร ไม่กลายเป็นสคริปต์\n";
    $guest = new Client();
    $cust->get("product.php?slug=$slug")->post("product.php?slug=$slug", ['action' => 'add_to_cart']);
    foreach ([
        ['หารายชื่อนักบัญชี', $guest, "accountants.php?q=xq$stamp", ['office']],
        ['โปรไฟล์นักบัญชี + รีวิว', $guest, "accountant.php?slug=$slug", ['office', 'offdesc', 'district', 'address', 'line', 'cust', 'accreview']],
        ['รายการปรึกษาด่วน', $guest, 'consultations.php', ['office']],
        ['ฟอร์มจองปรึกษา', $cust, "consultation-book.php?slug=$slug", ['office']],
        ['ร้านไฟล์', $guest, "shop.php?q=xq$stamp", ['title']],
        ['หน้าสินค้า + รีวิว', $guest, "product.php?slug=$slug", ['title', 'prodesc', 'cust', 'proreview']],
        ['ตะกร้า', $cust, 'cart.php', ['title']],
        ['ยืนยันคำสั่งซื้อ', $cust, 'checkout.php', ['title']],
        ['นัดของลูกค้า', $cust, 'account/consultations.php', ['office', 'topic', 'question', 'note']],
        ['ชำระค่าปรึกษา', $cust, "consultation-pay.php?booking=$bookingId", ['office']],
        ['ตั้งชื่อบัญชี', $cust, 'account/name.php', ['cust']],
        ['นัดของนักบัญชี', $prov, 'account/consultations.php', ['cust', 'topic', 'question', 'note', 'topics', 'intro']],
        ['ลูกค้าติดต่อ', $prov, 'account/leads.php', ['leadname', 'leadmsg']],
        ['แก้โปรไฟล์', $prov, 'account/profile.php', ['office', 'offdesc', 'address', 'line']],
        ['สินค้าของผู้ขาย', $prov, 'account/products.php', ['title']],
        ['แก้ไขสินค้า', $prov, "account/product-edit.php?id=$productId", ['title', 'prodesc']],
        ['หลังบ้าน: ข้อความติดต่อ', $admin, 'admin/messages.php', ['cmname', 'cmmsg']],
        ['หลังบ้าน: ผู้ใช้', $admin, "admin/users.php?q=xq$stamp", ['cust', 'prov']],
        ['หลังบ้าน: ผู้ใช้ 1 คน', $admin, "admin/user.php?id=$provId", ['prov', 'office', 'title', 'leadname']],
        ['หลังบ้าน: สินค้า', $admin, "admin/products.php?q=xq$stamp", ['title', 'prov']],
        ['หลังบ้าน: สินค้า 1 รายการ', $admin, "admin/product.php?id=$productId", ['title', 'prodesc', 'prov']],
        ['หลังบ้าน: ค้นหาทีมงาน', $admin, "admin/team.php?q=xq$stamp", ['cust', 'prov']],
    ] as [$name, $c, $path, $fields]) {
        $c->get($path);
        $missing = array_filter($fields, fn($f) => !str_contains($c->body, "xq$stamp$f&quot;"));
        $raw = preg_match("/xq{$stamp}[a-z]+\"|<script>alert\\(1\\)/", $c->body, $m) === 1;
        check("$name (" . implode(', ', $fields) . ')', $c->status === 200 && !$raw && !$missing && noPhpErrors($c),
            "status $c->status" . ($raw ? ", ไม่ escape: $m[0]" : '') . ($missing ? ', ไม่พบช่อง: ' . implode(', ', $missing) : ''));
    }
    $pdo->exec("UPDATE consultation_bookings SET status = 'confirmed' WHERE id = $bookingId");
    $prov->get('account/consultations.php')->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $bookingId, 'status' => 'confirmed', 'meeting_url' => 'javascript:alert(1)']);
    check('ลิงก์ห้องประชุมแบบ javascript: ไม่ถูกบันทึก', str_contains($prov->body, 'ต้องเป็น HTTPS') && $pdo->query("SELECT meeting_url FROM consultation_bookings WHERE id = $bookingId")->fetchColumn() === null);

    echo "SQL injection\n";
    $sqlOk = fn(Client $c) => $c->status > 0 && $c->status < 500 && !str_contains($c->body, 'SQLSTATE') && noPhpErrors($c);
    $breakers = ["'", '"', '\\', "1' OR '1'='1", "') OR 1=1 -- ", "1 OR 1=1", '1; SELECT 1'];
    foreach ([
        [$guest, 'shop.php', ['q', 'category', 'sort', 'free', 'page']],
        [$guest, 'accountants.php', ['q', 'province', 'service', 'position', 'work', 'page']],
        [$guest, 'accountant.php', ['slug']],
        [$guest, 'product.php', ['slug']],
        [$guest, 'consultation-book.php', ['slug']],
        [$guest, 'api/address.php', ['zip']],
        [$guest, 'reset-password.php', ['token']],
        [$cust, 'pay.php', ['order']],
        [$cust, 'account/receipt.php', ['order']],
        [$cust, 'download.php', ['product']],
        [$cust, 'consultation-pay.php', ['booking']],
        [$admin, 'admin/users.php', ['q', 'side', 'page']],
        [$admin, 'admin/user.php', ['id']],
        [$admin, 'admin/products.php', ['q', 'status', 'category', 'price', 'owner', 'from', 'to', 'sort', 'page']],
        [$admin, 'admin/product.php', ['id']],
        [$admin, 'admin/audit.php', ['admin', 'action_f', 'page']],
        [$admin, 'admin/team.php', ['q', 'id', 'add']],
        [$admin, 'admin/payouts.php', ['month', 'batch']],
    ] as [$c, $page, $params]) {
        $bad = [];
        foreach ($params as $p) foreach ($breakers as $b) if (!$sqlOk($c->get("$page?$p=" . rawurlencode($b)))) $bad[] = "$p=$b ($c->status)";
        check("$page: " . implode(', ', $params) . ' → ไม่มี error ของ SQL', !$bad, implode(' | ', $bad));
    }
    // เงื่อนไขที่เป็นจริงเสมอต้องไม่ดึงแถวอื่นออกมา (ค้นด้วยคำจริงต้องเจอก่อน ไม่อย่างนั้นข้อนี้ไม่มีความหมาย)
    foreach ([['shop.php', $guest, 'title'], ['accountants.php', $guest, 'office'], ['admin/users.php', $admin, 'cust'], ['admin/products.php', $admin, 'title'], ['admin/team.php', $admin, 'cust']] as [$page, $c, $field]) {
        $shows = fn(string $q) => str_contains($c->get("$page?q=" . rawurlencode($q))->body, "xq$stamp$field&quot;");
        $leaks = array_filter(["zz%' OR '1'='1", "zz%' OR 1=1 -- ", "zz%') OR 1=1 -- ", "zz%') OR ('1%'='1"], $shows);
        check("$page: OR 1=1 ในช่องค้นหาไม่คืนข้อมูลทั้งหมด", $shows("xq$stamp$field") && !$leaks, implode(' | ', $leaks));
    }
    $logged = fn(Client $c) => $c->get('account/')->status === 200;
    $bad = [];
    foreach ([[$custEmail . "' -- ", 'x'], ["' OR '1'='1' -- ", 'x'], ["' OR 1=1 -- @example.com", 'x'], [$custEmail, "' OR '1'='1"]] as [$login, $pw]) {
        $c = new Client();
        $c->get('login.php')->post('login.php', ['email' => $login, 'password' => $pw]);
        if (!$sqlOk($c) || $logged($c)) $bad[] = "$login / $pw";
    }
    check('ข้ามหน้าเข้าสู่ระบบด้วย SQL ไม่ได้', !$bad, implode(' | ', $bad));
    $evil = "O'Brien $stamp\"); DELETE FROM contact_messages; -- ";
    $guest->get('contact.php')->post('contact.php', ['name' => $evil, 'email' => "sqli$stamp@example.com", 'topic' => 'general', 'message' => $evil . 'ข้อความทดสอบระบบ', 'consent' => '1']);
    $row = $pdo->query("SELECT name FROM contact_messages WHERE email = 'sqli$stamp@example.com'")->fetchColumn();
    check('ฟอร์มติดต่อเก็บข้อความที่มีคำสั่ง SQL เป็นตัวอักษร', $sqlOk($guest) && $row === trim($evil) && (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE user_id = $custId")->fetchColumn() === 1, json_encode($row, JSON_UNESCAPED_UNICODE) . " status $guest->status");

    echo "Session\n";
    // ส่งคุกกี้เองทุกครั้ง เพื่อลองใช้รหัส session เก่าซ้ำ (Client เปลี่ยนคุกกี้ตามเซิร์ฟเวอร์อัตโนมัติ)
    $http = function (string $path, string $sid, ?array $post = null): array {
        $ch = curl_init(BASE . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIE => $sid === '' ? '' : "acct_sid=$sid"]);
        if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        $res = (string) curl_exec($ch);
        preg_match_all('/^Set-Cookie: (acct_sid=([^;\r\n]*)[^\r\n]*)/mi', $res, $m);
        preg_match('/name="_csrf" value="([a-f0-9]+)"/', $res, $t);
        return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'sid' => $m[2] ? end($m[2]) : $sid, 'cookie' => $m[1] ? end($m[1]) : '', 'csrf' => $t[1] ?? ''];
    };
    $r = $http('login.php', '');
    check('คุกกี้ session เป็น HttpOnly และ SameSite=Lax', stripos($r['cookie'], 'httponly') !== false && stripos($r['cookie'], 'samesite=lax') !== false, $r['cookie']);
    $planted = bin2hex(random_bytes(16));   // ผู้โจมตีตั้งรหัสไว้ก่อน แล้วหลอกให้เหยื่อเข้าสู่ระบบ (session fixation)
    $r = $http('login.php', $planted);
    $before = $r['sid'];
    $r = $http('login.php', $before, ['_csrf' => $r['csrf'], 'email' => $custEmail, 'password' => 'password123']);
    $after = $r['sid'];
    check('เข้าสู่ระบบแล้วได้รหัส session ใหม่', $r['status'] === 302 && $after !== $before && $after !== $planted && $http('account/', $after)['status'] === 200, "status {$r['status']}");
    check('รหัส session ก่อนเข้าสู่ระบบใช้เข้าบัญชีไม่ได้', $http('account/', $planted)['status'] === 302 && $http('account/', $before)['status'] === 302);
    $page = $http('account/', $after);
    $r = $http('logout.php', $after, ['_csrf' => $page['csrf']]);
    check('ออกจากระบบแล้ว รหัส session เดิมใช้ต่อไม่ได้', $page['csrf'] !== '' && $r['status'] === 302 && $r['sid'] !== $after && $http('account/', $after)['status'] === 302);
} finally {
    proc_terminate($proc);
    proc_close($proc);
    $pdo->exec("DELETE FROM contact_messages WHERE email = 'sqli$stamp@example.com'" . ($testUsers ? ' OR user_id IN (' . implode(',', $testUsers) . ')' : ''));
    $pdo->exec("DELETE FROM login_attempts WHERE login LIKE 'websec-%' OR login LIKE '%OR 1=1%' OR login LIKE '%''1''=''1%'");
    $pdo->exec("DELETE FROM admin_audit_log WHERE id > $auditMark");
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
}
finish();
