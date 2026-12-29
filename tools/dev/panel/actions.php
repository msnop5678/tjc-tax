<?php
// คำสั่งของแผง Dev (เรียกจาก router.php ซึ่งตรวจแล้วว่าเปิดจากเครื่องนี้)
// แก้ข้อมูลเฉพาะบัญชี dev-*@example.test และสินค้า slug dev-panel-*
if (PHP_SAPI !== 'cli-server' || empty($devLocal)) exit;

$action = substr($devPath, strlen('/__dev/'));
header('Cache-Control: no-store');

if ($action === 'panel.js' || $action === 'panel.css') {
    header('Content-Type: ' . ($action === 'panel.js' ? 'application/javascript' : 'text/css') . '; charset=utf-8');
    // แผงใช้ CSS ที่มากับสคริปต์ จึงไม่มีช่วงที่ยังไม่มีสี ส่วน panel.css แยกใช้ในหน้าเทียบจอ
    if ($action === 'panel.js') echo 'var tjcDevCss = ' . json_encode(file_get_contents(__DIR__ . '/panel.css')) . ";\n";
    readfile(__DIR__ . '/' . $action);
    return;
}
if ($action === 'screens') {
    require __DIR__ . '/screens.php';
    return;
}

require dirname(__DIR__, 3) . '/src/bootstrap.php';
$cfg = $GLOBALS['config'];
$pdo = Database::pdo();
const DEV_ACCOUNTS = ['buyer' => 'ลูกค้าทดสอบ', 'accountant' => 'ผู้ขายทดสอบ', 'admin' => 'แอดมินทดสอบ'];

/** id ของบัญชีทดสอบ (สร้างเมื่อเรียกครั้งแรก) */
function dev_account(string $role): int
{
    $pdo = Database::pdo();
    $email = "dev-$role@example.test";
    $st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $st->execute([$email]);
    if ($id = (int) $st->fetchColumn()) return $id;
    $id = Auth::register($email, bin2hex(random_bytes(24)), DEV_ACCOUNTS[$role], $role);
    $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ?')->execute([$id]);
    if ($role === 'accountant') {
        Providers::save($id, ['title' => 'นาย', 'first_name' => 'ผู้ขาย', 'last_name' => 'ทดสอบ', 'national_id' => '9000000000012',
            'address_line' => '1/1 ถนนทดสอบ', 'subdistrict' => 'คลองเตย', 'district' => 'คลองเตย', 'province' => 'กรุงเทพมหานคร', 'postcode' => '10110',
            'work_type' => 'freelance'], [(int) $pdo->query('SELECT id FROM positions ORDER BY sort LIMIT 1')->fetchColumn()]);
    }
    return $id;
}

/** ให้ผู้ขายทดสอบมีสินค้าของแผง $n ชิ้น คืนจำนวนที่มีจริง (สินค้าที่มีคำสั่งซื้อแล้วลบไม่ได้) */
function dev_products(int $n): int
{
    $pdo = Database::pdo();
    $sid = dev_account('accountant');
    $pdo->exec("DELETE p FROM products p WHERE p.seller_id = $sid AND p.slug LIKE 'dev-panel-%'
        AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.product_id = p.id) AND NOT EXISTS (SELECT 1 FROM entitlements en WHERE en.product_id = p.id)");
    $have = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE seller_id = $sid AND slug LIKE 'dev-panel-%'")->fetchColumn();
    if ($n > $have) {   // ทุกชิ้นใช้ไฟล์ตัวอย่างเดียวกัน
        $dir = $GLOBALS['config']['shop']['storage_dir'];
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $csv = "\xEF\xBB\xBFรายการ,จำนวนเงิน\nตัวอย่าง,100\n";
        file_put_contents("$dir/dev-panel.csv", $csv);
    }
    $cat = $pdo->query('SELECT MIN(id) FROM categories')->fetchColumn() ?: null;
    $status = ['approved', 'approved', 'pending', 'rejected', 'hidden', 'approved', 'draft', 'approved'];
    $addProduct = $pdo->prepare("INSERT INTO products (seller_id, category_id, title, slug, description, price_satang, file_types, status, reject_reason, approved_at)
        VALUES (?, ?, ?, ?, 'สินค้าจากแผง Dev', ?, 'csv', ?, ?, ?)");
    $addFile = $pdo->prepare("INSERT INTO product_files (product_id, storage_path, file_name, size_bytes, mime, sha256, version, scan_status, approved_at)
        VALUES (?, 'dev-panel.csv', 'dev-panel.csv', ?, 'text/csv', ?, 1, 'clean', ?)");
    for ($i = $have + 1; $i <= $n; $i++) {
        $s = $status[($i - 1) % count($status)];
        $ok = in_array($s, ['approved', 'hidden'], true) ? date('Y-m-d H:i:s') : null;
        $title = "สินค้าทดสอบ $i" . ($i % 5 === 0 ? ' แบบฟอร์มคำนวณภาษีหัก ณ ที่จ่ายและรายงานสรุปประจำเดือนสำหรับธุรกิจขนาดเล็ก' : '');
        $addProduct->execute([$sid, $cat, $title, 'dev-panel-' . bin2hex(random_bytes(5)), $i % 4 === 0 ? 0 : 19900, $s, $s === 'rejected' ? 'ภาพตัวอย่างไม่ตรงกับไฟล์จริง' : null, $ok]);
        $addFile->execute([(int) $pdo->lastInsertId(), strlen($csv), hash('sha256', $csv), $ok]);
    }
    return max($n, $have);
}

/** คำสั่งที่เตรียมไว้: run = argv ที่แผงรันได้ (ไม่มี = คัดลอกอย่างเดียว), off = เหตุผลที่รันไม่ได้ตอนนี้ */
function dev_commands(array $cfg): array
{
    $realKey = $cfg['payment']['provider'] === 'omise' && !str_starts_with($cfg['payment']['omise']['secret_key'], 'skey_test_');
    return [
        'mail' => ['name' => 'ส่งอีเมลที่ค้าง', 'cmd' => 'php tools/cron/send-mail.php', 'run' => [PHP_BINARY, 'tools/cron/send-mail.php'],
            'off' => $cfg['mail']['driver'] === 'log' ? '' : 'ตั้งส่งอีเมลจริงไว้ จึงไม่ให้รันจากแผง'],
        'sync' => ['name' => 'เทียบยอดกับ Omise', 'cmd' => 'php tools/cron/sync-payments.php', 'run' => [PHP_BINARY, 'tools/cron/sync-payments.php'],
            'off' => $realKey ? 'ไม่ได้ใช้คีย์ทดสอบของ Omise จึงไม่ให้รันจากแผง' : ''],
        'backup' => ['name' => 'สำรองฐานข้อมูล (เก็บ 14 ชุดล่าสุด)', 'cmd' => 'php tools/cron/backup.php', 'run' => [PHP_BINARY, 'tools/cron/backup.php']],
        'tax' => ['name' => 'ทดสอบภาษีบุคคล', 'cmd' => 'node tests/calculators/tax-engine.test.js', 'run' => ['node', 'tests/calculators/tax-engine.test.js']],
        'sme' => ['name' => 'ทดสอบเครื่องคำนวณ SME', 'cmd' => 'node tests/calculators/sme-calculators.test.js', 'run' => ['node', 'tests/calculators/sme-calculators.test.js']],
        'admin' => ['name' => 'สร้างบัญชีแอดมินจริง', 'cmd' => 'php tools/admin/make-admin.php <email>'],
        'demo' => ['name' => 'ใส่ข้อมูลตัวอย่าง (เฉพาะฐานข้อมูลที่ทิ้งได้)', 'cmd' => 'php tools/dev/seed-demo.php'],
    ];
}

if ($action === 'state') {
    $me = Auth::user();
    json_reply([
        'csrf' => csrf_token(),
        'user' => $me ? $me['display_name'] : 'ยังไม่ล็อกอิน',
        'role' => $me && preg_match('/^dev-(\w+)@example\.test$/', $me['email'], $m) ? $m[1] : ($me ? '' : 'guest'),
        'db' => $pdo->query('SELECT DATABASE()')->fetchColumn(),
        'payment' => $cfg['payment']['provider'],
        'mail' => $cfg['mail']['driver'],
        'live' => !$cfg['debug'],
        'products' => (int) $pdo->query("SELECT COUNT(*) FROM products p JOIN users u ON u.id = p.seller_id WHERE u.email = 'dev-accountant@example.test' AND p.slug LIKE 'dev-panel-%'")->fetchColumn(),
        'mails' => $pdo->query('SELECT id, subject, to_email, created_at FROM email_outbox ORDER BY id DESC LIMIT 15')->fetchAll(),
        'commands' => array_map(fn($c) => ['name' => $c['name'], 'cmd' => $c['cmd'], 'run' => isset($c['run']), 'off' => $c['off'] ?? ''], dev_commands($cfg)),
    ]);
}
if ($action === 'mail') {
    $st = $pdo->prepare('SELECT subject, html FROM email_outbox WHERE id = ?');
    $st->execute([(int) ($_GET['id'] ?? 0)]);
    if (!$m = $st->fetch()) not_found();
    header("Content-Security-Policy: sandbox allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation; default-src 'none'; img-src * data:; style-src 'unsafe-inline' https:; font-src https:");
    echo '<title>' . e($m['subject']) . '</title>' . $m['html'];
    return;
}
if ($action === 'error') error_page(500);   // หน้าที่ลูกค้าเห็นเมื่อเว็บขัดข้อง (ไม่ได้เกิด error จริง)

if (!is_post()) not_found();
verify_csrf();
if ($action === 'account') {
    $role = input('role');
    if ($role === 'guest') Auth::logout();
    elseif (isset(DEV_ACCOUNTS[$role])) Auth::login(dev_account($role), true);
    else json_reply(['message' => 'ไม่รู้จักบัญชีนี้'], 400);
    json_reply(['reload' => true]);
}
if ($action === 'products') {
    $n = (int) input('n');
    if (!in_array($n, [0, 5, 45], true)) json_reply(['message' => 'จำนวนไม่ถูกต้อง'], 400);
    $real = dev_products($n);
    json_reply(['reload' => $real === $n, 'message' => $real === $n ? '' : "เหลือ $real ชิ้น เพราะมีคำสั่งซื้อแล้วจึงลบไม่ได้"]);
}
if ($action === 'live') {
    $on = input('on') === '1';
    // โหมดเว็บจริงส่งอีเมลแจ้ง error จึงเปิดได้เฉพาะตอนที่อีเมลเขียนลงไฟล์
    if ($on && $cfg['mail']['driver'] !== 'log') json_reply(['message' => 'ตั้งส่งอีเมลจริงไว้ จึงเปิดโหมดเว็บจริงไม่ได้'], 409);
    setcookie('dev_live', $on ? '1' : '', ['expires' => $on ? 0 : 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    json_reply(['reload' => true]);
}
if ($action === 'run') {
    $c = dev_commands($cfg)[input('key')] ?? null;
    if (!$c || !isset($c['run'])) json_reply(['message' => 'ไม่มีคำสั่งนี้'], 400);
    if (!empty($c['off'])) json_reply(['message' => $c['off']], 409);
    session_write_close();
    set_time_limit(180);
    putenv('PHP_BIN=' . PHP_BINARY);
    $p = @proc_open($c['run'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, APP_ROOT);
    if (!is_resource($p)) json_reply(['message' => 'เปิดโปรแกรม ' . $c['run'][0] . ' ไม่ได้'], 500);
    fclose($pipes[0]);
    $out = mb_scrub((string) stream_get_contents($pipes[1]), 'UTF-8');
    fclose($pipes[1]);
    json_reply(['code' => proc_close($p), 'output' => mb_substr(trim($out), -8000) ?: '(ไม่มีข้อความ)']);
}
not_found();
