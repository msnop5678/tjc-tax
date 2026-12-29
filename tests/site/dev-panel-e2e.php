<?php
// ทดสอบแผง Dev (tools/dev/panel): ไม่โผล่นอกเครื่องพัฒนา สลับบัญชี สินค้าทดสอบ โหมดเว็บจริง และคำสั่ง
// เปิดเว็บเองด้วย php -S (พอร์ต 8090 ต้องว่าง) สร้างแล้วลบบัญชี dev-*@example.test
// รัน: php tests/site/dev-panel-e2e.php
declare(strict_types=1);
define('BASE', 'http://127.0.0.1:8090/');
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$devIds = fn(): array => $pdo->query("SELECT id FROM users WHERE email LIKE 'dev-%@example.test'")->fetchAll(PDO::FETCH_COLUMN);
if ($devIds()) exit("มีบัญชี dev-*@example.test อยู่แล้ว ชุดนี้จะลบทิ้ง จึงไม่รัน ให้ใช้ฐานข้อมูลที่ทิ้งได้\n");
$mark = outbox_mark();
$others = $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$log = sys_get_temp_dir() . '/dev-panel-' . getmypid();
$env = ['PAYMENT_PROVIDER' => 'mock', 'ALERT_LOG_DIR' => $log, ...test_server_env(8090)];
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:8090', __DIR__ . '/../../tools/dev/panel/router.php'], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pp, dirname(__DIR__, 2), $env);
for ($i = 0; $i < 50; $i++) { if (@file_get_contents(BASE . 'index.php') !== false) break; usleep(100000); }

/** GET ด้วย header เอง (Client ใส่ header เฉพาะ POST) */
$raw = function (string $path, array $headers): array {
    $ch = curl_init(BASE . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers]);
    $b = (string) curl_exec($ch);
    return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $b];
};

try {
    $tag = '/__dev/panel.js';
    $doc = 'Sec-Fetch-Dest: document';
    check('หน้าที่เปิดในแท็บมีแผง', str_contains($raw('index.php', [$doc])[1], $tag));
    check('iframe, fetch และไฟล์ JS ไม่มีแผง', !str_contains($raw('index.php', ['Sec-Fetch-Dest: iframe'])[1] . $raw('index.php', [])[1] . $raw('assets/js/site.js', [$doc])[1], $tag));
    [$code, $b] = $raw('__dev/state', ['Host: evil.example']);
    check('เปิดด้วยชื่อโดเมนอื่น → ไม่มีแผงและเรียกคำสั่งไม่ได้', $code === 404 && !str_contains($b, 'csrf"') && !str_contains($raw('index.php', [$doc, 'Host: evil.example'])[1], $tag));
    [$code, $b] = $raw('__dev/state', ['X-Forwarded-For: 1.2.3.4']);
    check('เปิดผ่าน proxy → เรียกคำสั่งไม่ได้', $code === 404 && !str_contains($b, 'csrf"'));
    $hits = [];
    foreach (['public', 'src'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT . "/$dir", FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match('/\.(php|js)$/', (string) $f) && str_contains((string) file_get_contents((string) $f), '__dev')) $hits[] = (string) $f;
        }
    }
    check('โค้ดของเว็บไม่อ้างถึงแผง', $hits === [], implode(', ', $hits));

    $c = new Client();
    $state = function () use ($c): array { return json_decode($c->get('__dev/state')->body, true); };
    $do = function (string $action, array $data) use ($c, $state): ?array {
        return json_decode($c->post("__dev/$action", $data + ['_csrf' => $state()['csrf']], false)->body, true);
    };
    check('เปิดแผงเฉย ๆ ไม่สร้างบัญชี', $state()['role'] === 'guest' && $devIds() === []);
    $c->post('__dev/account', ['role' => 'admin'], false);
    check('ไม่มีรหัสฟอร์ม → 403 และไม่สลับบัญชี', $c->status === 403 && $devIds() === []);
    check('GET สลับบัญชีไม่ได้', $c->get('__dev/account?role=admin')->status === 404 && $devIds() === []);

    $do('account', ['role' => 'admin']);
    check('สลับเป็นแอดมิน → เข้าหลังบ้านได้', $state()['role'] === 'admin' && $c->get('admin/')->status === 200 && noPhpErrors($c));
    $do('account', ['role' => 'buyer']);
    check('สลับเป็นลูกค้า → เข้าหลังบ้านไม่ได้', $state()['role'] === 'buyer' && $c->get('admin/')->status !== 200);
    $do('account', ['role' => 'accountant']);
    check('สลับเป็นผู้ขาย → เปิดหน้าสินค้าของฉันได้', $c->get('account/products.php')->status === 200 && str_contains($c->body, 'สินค้าของฉัน') && !str_contains($c->body, 'sell-gate'));
    $do('account', ['role' => 'accountant']);
    check('กดซ้ำไม่สร้างบัญชีเพิ่ม', count($devIds()) === 3);

    $do('products', ['n' => 45]);
    $many = $state()['products'];
    $do('products', ['n' => 5]);
    check('สินค้าทดสอบ 45 แล้วลดเหลือ 5', $many === 45 && $state()['products'] === 5 && $c->get('account/products.php')->status === 200 && noPhpErrors($c));
    $do('products', ['n' => 9999]);
    check('จำนวนอื่นไม่รับ', $c->status === 400 && $state()['products'] === 5);
    $do('products', ['n' => 0]);
    check('ลบเหลือ 0 และไม่แตะสินค้าของคนอื่น', $state()['products'] === 0 && $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn() === $others);

    $do('account', ['role' => 'admin']);
    $do('live', ['on' => '1']);
    check('เปิดโหมดเว็บจริงแล้วยังเป็นแอดมินอยู่', $state()['live'] === true && $state()['role'] === 'admin');
    check('ปุ่มดูหน้าเว็บขัดข้อง → หน้าที่ลูกค้าเห็น แม้ไม่ได้เปิดโหมดเว็บจริง', $c->get('__dev/error')->status === 500 && str_contains($c->body, 'site-header') && noPhpErrors($c));
    check('หน้าขัดข้องยังมีแผง', str_contains($raw('__dev/error', [$doc])[1], $tag));
    check('โหมดเว็บจริงมีผลเฉพาะเบราว์เซอร์นี้', json_decode((string) file_get_contents(BASE . '__dev/state'), true)['live'] === false);
    $do('live', ['on' => '0']);
    check('ปิดโหมดเว็บจริงได้', $state()['live'] === false);

    $r = $do('run', ['key' => 'mail']);
    check('รันคำสั่งที่เตรียมไว้ได้และเห็นผล', ($r['code'] ?? null) === 0 && str_contains($r['output'], 'ส่งสำเร็จ'), json_encode($r, JSON_UNESCAPED_UNICODE));
    $do('run', ['key' => 'demo']);
    $a = $c->status;
    $do('run', ['key' => 'whoami']);
    check('คำสั่งนอกรายการหรือแบบคัดลอกอย่างเดียว รันไม่ได้', $a === 400 && $c->status === 400);

    $id = Mail::queue('dev-buyer@example.test', 'ทดสอบ', 'side_changed', ['side' => 'customer', 'from' => 'นักบัญชี', 'to' => 'ลูกค้า', 'by' => 'ทดสอบ', 'changedAt' => 'วันนี้']);
    $c->get("__dev/mail?id=$id");
    check('เปิดอ่านอีเมลได้ และสคริปต์ในอีเมลไม่ทำงาน', $c->status === 200 && str_contains((string) $c->header('Content-Security-Policy'), 'sandbox') && !str_contains((string) $c->header('Content-Security-Policy'), 'allow-scripts'));
    $c->get('__dev/screens?w=390,1280&u=' . rawurlencode('//evil.example/'));
    check('หน้าเทียบจอเปิดได้เฉพาะในเว็บเรา', str_contains($c->body, "now = '390,1280'") && !str_contains($c->body, 'evil'));
} finally {
    proc_terminate($proc);
    dev_delete_users($devIds());
    outbox_cleanup($mark);
    foreach (glob("$log/*") ?: [] as $f) @unlink($f);
    @rmdir($log);
}
finish();
