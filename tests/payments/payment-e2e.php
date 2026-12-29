<?php
// ทดสอบการรับชำระเงินผ่าน Opn Payments กับเซิร์ฟเวอร์ Opn ปลอม
// เปิดเว็บด้วย php -S (พอร์ต 8090) พร้อมตั้งค่า PAYMENT_PROVIDER=omise โดยไม่กระทบ Apache
// รัน: php tests/payments/payment-e2e.php
declare(strict_types=1);
define('BASE', 'http://127.0.0.1:8090/');
const FAKE = 'http://127.0.0.1:8765';
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$stateFile = sys_get_temp_dir() . "/fake-omise-$stamp.json";
$env = [
    'PAYMENT_PROVIDER' => 'omise', 'OMISE_PUBLIC_KEY' => 'pkey_test_fake', 'OMISE_SECRET_KEY' => 'skey_test_fake',
    'OMISE_API_BASE' => FAKE, 'SITE_URL' => 'http://127.0.0.1:8090', 'FAKE_OMISE_STATE' => $stateFile,
    ...test_server_env(8090, 8765),
];
$procs = [];
foreach ([['127.0.0.1:8765', __DIR__ . '/../support/fake-omise.php'], ['127.0.0.1:8090', __DIR__ . '/../app-router.php']] as [$addr, $router]) {
    $procs[] = proc_open([PHP_BINARY, '-S', $addr, $router], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, dirname(__DIR__, 2), $env);
}
for ($i = 0; $i < 50; $i++) { if (@file_get_contents(BASE . 'index.php') !== false && @fsockopen('127.0.0.1', 8765)) break; usleep(100000); }

$testUsers = [];
$mailMark = outbox_mark();
$fake = fn(string $path) => json_decode((string) @file_get_contents(FAKE . $path), true);
function register_user(Client $c, string $email): int
{
    global $pdo, $testUsers;
    $c->get('register.php');
    test_register($c, ['display_name' => 'ผู้ซื้อ', 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    return $id;
}
/** ซื้อสินค้า 1 ชิ้นจนถึงหน้าชำระเงิน คืน order */
function new_order(Client $c, array $product): array
{
    global $pdo;
    $u = 'product.php?slug=' . rawurlencode($product['slug']);
    $c->get($u);
    $c->post($u, ['action' => 'buy_now']);
    $c->follow();
    $c->post('checkout.php', ['accept' => 1]);
    preg_match('/order=([A-Z0-9-]+)/', (string) $c->location, $m);
    $c->follow();
    return $pdo->query('SELECT * FROM orders WHERE order_no = ' . $pdo->quote($m[1] ?? ''))->fetch();
}
$status = fn(array $o) => $pdo->query("SELECT status FROM orders WHERE id = {$o['id']}")->fetchColumn();
$attempt = fn(array $o) => $pdo->query("SELECT * FROM payment_attempts WHERE order_id = {$o['id']} ORDER BY id DESC LIMIT 1")->fetch();

try {
    $products = $pdo->query("SELECT * FROM products WHERE status = 'approved' AND price_satang >= 2000 ORDER BY id LIMIT 4")->fetchAll();
    $b = new Client();
    $buyerId = register_user($b, "pay$stamp@example.com");

    echo "หน้าชำระเงิน\n";
    $o1 = new_order($b, $products[0]);
    check('หน้าชำระเงินแสดง PromptPay และบัตร', $b->status === 200 && str_contains($b->body, 'PromptPay QR') && str_contains($b->body, 'บัตรเครดิต / เดบิต') && noPhpErrors($b));
    check('โหลด omise.js และใช้ public key (ไม่มี secret key ในหน้า)', str_contains($b->body, 'cdn.omise.co/omise.js') && str_contains($b->body, 'pkey_test_fake') && !str_contains($b->body, 'skey_'));
    check('แสดงป้ายโหมดทดสอบ', str_contains($b->body, 'โหมดทดสอบของ Opn'));

    echo "PromptPay\n";
    $b->post('pay.php?order=' . $o1['order_no'], ['action' => 'promptpay']);
    $b->follow();
    $a1 = $attempt($o1);
    check('สร้าง QR → บันทึก attempt สถานะ pending', $a1 && $a1['status'] === 'pending' && $a1['method'] === 'promptpay' && str_starts_with($a1['charge_id'], 'chrg_test_'));
    $ch = $fake('/_test/get/' . $a1['charge_id']);
    check('ส่งยอดเงิน (สตางค์) และเลขคำสั่งซื้อไปที่ Opn ถูกต้อง', (int) $ch['amount'] === (int) $o1['total_satang'] && $ch['metadata']['order_id'] === (string) $o1['id'] && $ch['currency'] === 'thb');
    check('return_uri ชี้กลับมาที่เว็บเรา', str_starts_with($ch['return_uri'], 'http://127.0.0.1:8090/pay-return.php?order='));
    check('QR อายุ 15 นาที', abs(strtotime($a1['expires_at']) - time() - 900) < 60, (string) $a1['expires_at']);
    check('แสดงรูป QR และกำลังรอการชำระ', str_contains($b->body, 'class="qr-img"') && str_contains($b->body, 'รอการชำระเงิน'));
    $b->post('pay.php?order=' . $o1['order_no'], ['action' => 'promptpay']);
    check('กดสร้าง QR ซ้ำ → ใช้ QR เดิม ไม่สร้าง charge ใหม่', (int) $pdo->query("SELECT COUNT(*) FROM payment_attempts WHERE order_id = {$o1['id']}")->fetchColumn() === 1);
    $b->get('pay-status.php?order=' . $o1['order_no']);
    check('pay-status ตอบ pending', json_decode($b->body, true)['status'] === 'pending');

    $g = new Client();
    $fakeEvent = json_encode(['object' => 'event', 'id' => "evnt_test_fake$stamp", 'key' => 'charge.complete',
        'data' => ['object' => 'charge', 'id' => $a1['charge_id'], 'status' => 'successful', 'paid' => true, 'amount' => $o1['total_satang']]]);
    $g->postRaw('webhooks/omise.php', $fakeEvent);
    check('webhook ปลอมอ้างว่าจ่ายแล้ว แต่ Opn ยังไม่ได้รับเงิน → ไม่เชื่อ ยังไม่จ่าย', $g->status === 200 && $status($o1) === 'pending');

    $b->get('pay.php?order=' . $o1['order_no']);
    $b->post('pay.php?order=' . $o1['order_no'], ['action' => 'test_mark_paid']);
    check('ลูกค้าสแกนจ่าย (โหมดทดสอบ) → คำสั่งซื้อ paid', $status($o1) === 'paid');
    check('attempt = successful + payments บันทึก charge id', $attempt($o1)['status'] === 'successful'
        && $pdo->query("SELECT provider_ref FROM payments WHERE order_id = {$o1['id']}")->fetchColumn() === $a1['charge_id']);
    check('ได้สิทธิ์ดาวน์โหลด + อีเมลใบเสร็จ', Shop::owns($buyerId, (int) $products[0]['id'])
        && (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE id > $mailMark AND template = 'order_paid_buyer' AND to_email = 'pay$stamp@example.com'")->fetchColumn() === 1);
    $b->get('pay-status.php?order=' . $o1['order_no']);
    $st = json_decode($b->body, true);
    $b->get('pay.php?order=' . $o1['order_no']);
    check('pay-status ตอบ paid → pay.php แจ้งผลแล้วพาไปหน้าไฟล์ของฉัน', $st['status'] === 'paid' && str_contains($st['redirect'], 'pay.php?order=' . $o1['order_no']) && str_contains((string) $b->location, 'purchases.php'));

    $evt = json_encode(['object' => 'event', 'id' => "evnt_test_real$stamp", 'key' => 'charge.complete', 'data' => ['object' => 'charge', 'id' => $a1['charge_id']]]);
    $g->postRaw('webhooks/omise.php', $evt);
    check('webhook จริงมาหลังจ่ายแล้ว → ไม่ทำซ้ำ', str_contains($g->body, 'synced: successful') && (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE order_id = {$o1['id']}")->fetchColumn() === 1);
    $g->postRaw('webhooks/omise.php', $evt);
    check('event เดิมส่งซ้ำ → ข้าม', str_contains($g->body, 'duplicate event'));
    $g->get('webhooks/omise.php');
    check('webhook รับแค่ POST', $g->status === 405);
    $g->postRaw('webhooks/omise.php', 'not json');
    check('webhook ข้อมูลเสีย → ไม่ error', $g->status === 200 && str_contains($g->body, 'ignored'));

    echo "QR หมดอายุ\n";
    $o2 = new_order($b, $products[1]);
    $b->post('pay.php?order=' . $o2['order_no'], ['action' => 'promptpay']);
    $a2 = $attempt($o2);
    $fake('/_test/expire/' . $a2['charge_id']);
    sleep(3);   // pay-status ถาม Opn ไม่เกิน 1 ครั้ง / 3 วินาที
    $b->get('pay-status.php?order=' . $o2['order_no']);
    check('QR หมดอายุ → pay-status ตอบ expired', json_decode($b->body, true)['status'] === 'expired' && $attempt($o2)['status'] === 'expired');
    $b->get('pay.php?order=' . $o2['order_no']);
    check('หน้าชำระเงินให้สร้าง QR ใหม่ได้', str_contains($b->body, 'สร้าง QR สำหรับชำระเงิน'));

    echo "บัตร\n";
    $b->post('pay.php?order=' . $o2['order_no'], ['action' => 'card', 'omiseToken' => 'tokn_test_declined']);
    $b->follow();
    check('บัตรถูกปฏิเสธ → แจ้งเหตุผลภาษาไทย คำสั่งซื้อยังรอชำระ', str_contains($b->body, 'ยอดเงินในบัตรไม่พอ') && $status($o2) === 'pending');
    $b->post('pay.php?order=' . $o2['order_no'], ['action' => 'card', 'omiseToken' => '"><script>']);
    $b->follow();
    check('token รูปแบบผิด → ปฏิเสธ', $status($o2) === 'pending' && !str_contains($b->body, '"><script>'));
    $b->post('pay.php?order=' . $o2['order_no'], ['action' => 'card', 'omiseToken' => 'tokn_test_ok']);
    check('บัตรผ่าน → ไปหน้าไฟล์ของฉัน คำสั่งซื้อ paid', str_contains((string) $b->location, 'purchases.php') && $status($o2) === 'paid');

    $o3 = new_order($b, $products[2]);
    $b->post('pay.php?order=' . $o3['order_no'], ['action' => 'card', 'omiseToken' => 'tokn_test_3ds']);
    check('บัตรที่ต้องยืนยัน OTP → ส่งไปหน้า 3-D Secure ของธนาคาร', str_starts_with((string) $b->location, FAKE . '/3ds/chrg_test_'));
    check('ระหว่างรอ OTP ยังไม่ถือว่าจ่าย', $status($o3) === 'pending');
    $b->follow();     // ธนาคารยืนยันแล้วพากลับ pay-return.php
    check('ยืนยัน OTP แล้วกลับมาที่ pay-return', str_contains((string) $b->location, 'pay-return.php'));
    $b->follow();
    check('pay-return ตรวจกับ Opn → paid → ไปหน้าไฟล์ของฉัน', $status($o3) === 'paid' && str_contains((string) $b->location, 'purchases.php'));

    echo "ความปลอดภัย / กรณีผิดปกติ\n";
    $o4 = new_order($b, $products[3]);
    $b->post('pay.php?order=' . $o4['order_no'], ['action' => 'promptpay']);
    $a4 = $attempt($o4);
    $fake('/_test/tamper/' . $a4['charge_id'] . '?amount=2000');
    $b->get('pay.php?order=' . $o4['order_no']);
    $b->post('pay.php?order=' . $o4['order_no'], ['action' => 'test_mark_paid']);
    check('ยอดที่ Opn ได้รับไม่ตรงกับคำสั่งซื้อ → ไม่ถือว่าจ่าย', $status($o4) === 'pending' && str_contains((string) $attempt($o4)['failure_message'], 'ยอดเงินไม่ตรง'));

    $b->get('pay.php?order=' . $o4['order_no']);
    $b->post('pay.php?order=' . $o4['order_no'], ['action' => 'promptpay']);
    $qr = $attempt($o4);
    $b->get('pay.php?order=' . $o4['order_no']);
    $b->post('pay.php?order=' . $o4['order_no'], ['action' => 'card', 'omiseToken' => 'tokn_test_ok']);
    check('มี QR ค้างอยู่ แล้วจ่ายด้วยบัตร → paid', $status($o4) === 'paid');
    (new OmiseClient(['public_key' => 'pkey_test_fake', 'secret_key' => 'skey_test_fake', 'api_base' => FAKE, 'timeout' => 5]))->markAsPaid($qr['charge_id']);
    $g->postRaw('webhooks/omise.php', json_encode(['object' => 'event', 'id' => "evnt_dup$stamp", 'key' => 'charge.complete', 'data' => ['object' => 'charge', 'id' => $qr['charge_id']]]));
    $dup = $pdo->query('SELECT * FROM payment_attempts WHERE charge_id = ' . $pdo->quote($qr['charge_id']))->fetch();
    check('ลูกค้าสแกน QR เก่าจ่ายซ้ำ → ทำเครื่องหมาย "ต้องคืนเงิน"', $dup['status'] === 'duplicate' && str_contains($dup['failure_message'], 'คืนเงิน'));
    check('จ่ายซ้ำไม่สร้างยอดขาย/สิทธิ์ซ้ำ', (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE order_id = {$o4['id']}")->fetchColumn() === 1);

    $admin = new Client();
    $adminId = register_user($admin, "padmin$stamp@example.com");
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $adminId");
    $admin->get('admin/?tab=orders');
    check('แอดมินเห็นแจ้งเตือนรายการที่ต้องคืนเงิน', str_contains($admin->body, 'มีรายการที่ต้องคืนเงิน') && str_contains($admin->body, $qr['charge_id']) && noPhpErrors($admin));
    check('วิธีคืนเงิน: พร้อมเพย์โอนคืนเอง บัตรคืนที่ Opn', str_contains($admin->body, 'พร้อมเพย์: โอนคืนเข้าบัญชีลูกค้า') && str_contains($admin->body, 'โอนเงินคืนเข้าบัญชีลูกค้าแล้ว?') && str_contains($admin->body, 'คืนเงินลูกค้าใน Opn Dashboard แล้ว?'));

    $other = new Client();
    register_user($other, "other$stamp@example.com");
    $other->get('pay-status.php?order=' . $o1['order_no']);
    check('คนอื่นเช็กสถานะคำสั่งซื้อของเราไม่ได้', $other->status === 404);
    $other->get('pay-return.php?order=' . $o1['order_no']);
    check('คนอื่นเปิด pay-return ของเราไม่ได้', $other->status === 404);

    $n = new Client();
    register_user($n, "policy$stamp@example.com");
    $n->get('product.php?slug=' . rawurlencode($products[0]['slug']));
    $n->post('product.php?slug=' . rawurlencode($products[0]['slug']), ['action' => 'add_to_cart']);
    $n->get('checkout.php');
    check('หน้ายืนยันคำสั่งซื้อแสดงนโยบายคืนเงิน', $n->status === 200 && str_contains($n->body, 'นโยบายคืนเงิน') && noPhpErrors($n));

    echo "ไฟล์สินค้าหายจากเครื่องหลังวางขาย\n";
    $gone = $products[0];
    $goneUrl = 'product.php?slug=' . rawurlencode($gone['slug']);
    $o5 = new_order($other, $gone);
    $holder = new Client();   // สร้าง QR ไว้ก่อนไฟล์หาย แล้วจ่ายทีหลัง
    $holderId = register_user($holder, "qr$stamp@example.com");
    $o6 = new_order($holder, $gone);
    $holder->post('pay.php?order=' . $o6['order_no'], ['action' => 'promptpay']);
    $mails = fn(string $tpl, string $to) => (string) $pdo->query("SELECT html FROM email_outbox WHERE id > $mailMark AND template = '$tpl' AND to_email = '$to$stamp@example.com' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $waiting = fn() => in_array($o6['order_no'], array_column(Shop::undelivered(), 'order_no'), true);
    $goneFile = Uploads::absolutePath(Shop::currentFile((int) $gone['id'])['storage_path']);
    $used = fn() => (int) $pdo->query("SELECT download_count FROM entitlements WHERE user_id = $buyerId AND product_id = {$gone['id']}")->fetchColumn();
    $usedBefore = $used();
    $late = new Client();
    $lateId = register_user($late, "late$stamp@example.com");
    $late->get($goneUrl);
    $late->post($goneUrl, ['action' => 'add_to_cart']);
    rename($goneFile, "$goneFile.bak");
    try {
        $late->get('checkout.php');
        check('ของในตะกร้าที่ไฟล์หาย → ไปหน้ายืนยันคำสั่งซื้อไม่ได้', $late->status === 302 && str_contains((string) $late->location, 'cart.php'));
        $late->get($goneUrl);
        check('หน้าสินค้าไม่มีปุ่มซื้อ และบอกว่าไม่พร้อมขาย', !str_contains($late->body, 'value="buy_now"') && str_contains($late->body, 'ไม่พร้อมขายชั่วคราว') && noPhpErrors($late));
        $late->post($goneUrl, ['action' => 'buy_now']);
        check('ส่งคำสั่งซื้อตรง ๆ → ไม่เข้าตะกร้า', !$pdo->query("SELECT 1 FROM cart_items WHERE user_id = $lateId")->fetchColumn());
        $other->get('pay.php?order=' . $o5['order_no']);
        check('คำสั่งซื้อที่ค้างจ่าย → ไม่แสดงช่องทางจ่าย แต่ยังยกเลิกได้', str_contains($other->body, 'ยังชำระเงินไม่ได้') && !str_contains($other->body, 'PromptPay QR') && str_contains($other->body, 'value="cancel"') && noPhpErrors($other));
        $other->post('pay.php?order=' . $o5['order_no'], ['action' => 'card', 'omiseToken' => 'tokn_test_ok']);
        check('ส่งคำสั่งจ่ายตรง ๆ → ไม่ตัดเงิน', $status($o5) === 'pending' && !$attempt($o5));
        $b->get('download.php?product=' . $gone['id']);
        check('ผู้ที่ซื้อแล้วดาวน์โหลด → แจ้งให้ติดต่อทีมงาน ไม่เสียจำนวนครั้ง', $b->status === 302 && $used() === $usedBefore);

        $o6Charge = $attempt($o6)['charge_id'];
        (new OmiseClient(['public_key' => 'pkey_test_fake', 'secret_key' => 'skey_test_fake', 'api_base' => FAKE, 'timeout' => 5]))->markAsPaid($o6Charge);
        $g->postRaw('webhooks/omise.php', json_encode(['object' => 'event', 'id' => "evnt_gone$stamp", 'key' => 'charge.complete', 'data' => ['object' => 'charge', 'id' => $o6Charge]]));
        check('จ่าย QR เก่าหลังไฟล์หาย → บันทึกว่าจ่ายแล้ว และอยู่ในรายการที่ลูกค้ายังไม่ได้ไฟล์', $status($o6) === 'paid' && Shop::owns($holderId, (int) $gone['id']) && $waiting());
        check('อีเมลถึงลูกค้าบอกตามจริง + แจ้งแอดมิน', str_contains($mails('order_paid_buyer', 'qr'), 'ยังดาวน์โหลดไม่ได้ชั่วคราว') && !str_contains($mails('order_paid_buyer', 'qr'), 'ไฟล์พร้อมให้ดาวน์โหลดแล้ว')
            && str_contains($mails('order_file_missing_admin', 'padmin'), $o6['order_no']));
        $holder->get('pay-status.php?order=' . $o6['order_no']);   // หน้า QR ที่เปิดค้างไว้
        check('หน้า QR ที่เปิดค้าง → พาไปหน้าที่แจ้งว่าไฟล์ยังไม่พร้อม', str_contains(json_decode($holder->body, true)['redirect'] ?? '', 'pay.php?order=' . $o6['order_no']));
        $holder->get('pay.php?order=' . $o6['order_no']);
        $holder->follow();
        check('หน้าไฟล์ของฉันไม่บอกให้ดาวน์โหลด', str_contains($holder->body, 'ได้รับเงินแล้ว แต่บางไฟล์') && !str_contains($holder->body, 'ดาวน์โหลดไฟล์ได้เลย') && !str_contains($holder->body, 'download.php?product=' . $gone['id']) && noPhpErrors($holder));
        $admin->get('admin/?tab=orders');
        check('แอดมินเห็นรายการไฟล์หาย', str_contains($admin->body, 'ลูกค้าจ่ายแล้วแต่ไฟล์หาย') && str_contains($admin->body, "qr$stamp@example.com") && noPhpErrors($admin));
    } finally {
        rename("$goneFile.bak", $goneFile);
    }
    $other->get('pay.php?order=' . $o5['order_no']);
    check('ไฟล์กลับมา → จ่ายเงินได้ตามเดิม', str_contains($other->body, 'PromptPay QR'));
    $holder->get('account/purchases.php');
    check('ไฟล์กลับมา → ลูกค้าที่จ่ายแล้วโหลดได้ และหายจากรายการ', str_contains($holder->body, 'download.php?product=' . $gone['id']) && !$waiting());

    echo "จ่ายแล้วแต่ผลมาไม่ถึง\n";
    $api = new OmiseClient(['public_key' => 'pkey_test_fake', 'secret_key' => 'skey_test_fake', 'api_base' => FAKE, 'timeout' => 5]);
    $event = fn(string $id, string $charge) => json_encode(['object' => 'event', 'id' => "evnt_$id$stamp", 'key' => 'charge.complete', 'data' => ['object' => 'charge', 'id' => $charge]]);
    $cron = function () use ($env): string {
        $p = proc_open([PHP_BINARY, 'tools/cron/sync-payments.php'], [1 => ['pipe', 'w'], 2 => ['file', 'NUL', 'w']], $io, dirname(__DIR__, 2), $env);
        $out = stream_get_contents($io[1]);
        return proc_close($p) . ' ' . $out;
    };
    $pay = fn(array $o, string $token = 'tokn_test_ok') => $api->createCharge(['amount' => (int) $o['total_satang'], 'currency' => 'thb', 'card' => $token, 'metadata' => ['order_id' => $o['id'], 'order_no' => $o['order_no']]])['id'];
    $w = new Client();
    $wId = register_user($w, "lost$stamp@example.com");
    $o7 = new_order($w, $products[0]);
    $w->post('pay.php?order=' . $o7['order_no'], ['action' => 'promptpay']);
    $c7 = $attempt($o7)['charge_id'];
    $api->markAsPaid($c7);
    $fake('/_test/down?on=1');
    $g->postRaw('webhooks/omise.php', $event('retry', $c7));
    $first = $g->status;
    $fake('/_test/down');
    check('ติดต่อ Opn ไม่ได้ตอนรับ webhook → ตอบ 500 ให้ส่งใหม่', $first === 500 && $status($o7) === 'pending');
    $g->postRaw('webhooks/omise.php', $event('retry', $c7));
    check('webhook เดิมส่งมาใหม่ → ทำต่อจนคำสั่งซื้อ paid', $g->status === 200 && $status($o7) === 'paid');
    $g->postRaw('webhooks/omise.php', $event('retry', $c7));
    check('ทำสำเร็จแล้วส่งมาอีก → ข้าม', str_contains($g->body, 'duplicate event'));

    $o8 = new_order($w, $products[1]);
    $c8 = $pay($o8);   // ตัดบัตรผ่านที่ Opn แต่เว็บไม่ได้รับคำตอบ
    $cron();
    check('charge ที่เพิ่งสร้าง → cron ยังไม่แตะ (คำขอของลูกค้าอาจกำลังบันทึก)', !$attempt($o8));
    $fake("/_test/old/$c8");
    $out = $cron();
    check('ตัดบัตรผ่านแต่ระบบไม่มีบันทึก → cron พบ และคำสั่งซื้อ paid', $status($o8) === 'paid' && $attempt($o8)['status'] === 'successful' && $attempt($o8)['method'] === 'card' && str_starts_with($out, '0 '), $out);
    $second = $pay($o8);
    $fake("/_test/old/$second");
    $cron();
    check('ลูกค้ากดจ่ายซ้ำหลังเน็ตหลุด → รายการที่สองขึ้นให้คืนเงิน', $attempt($o8)['charge_id'] === $second && $attempt($o8)['status'] === 'duplicate');
    $pdo->exec('UPDATE payment_attempts SET status = \'refunded\' WHERE charge_id = ' . $pdo->quote($second));
    $cron();
    $g->postRaw('webhooks/omise.php', $event('late', $second));
    check('คืนเงินแล้ว → cron และ webhook ไม่ทำให้กลับมาค้างอีก', $attempt($o8)['status'] === 'refunded' && (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE order_id = {$o8['id']}")->fetchColumn() === 1);

    $o9 = new_order($w, $products[2]);
    $w->post('pay.php?order=' . $o9['order_no'], ['action' => 'promptpay']);
    $w->get('pay.php?order=' . $o9['order_no']);
    $api->markAsPaid($attempt($o9)['charge_id']);
    $w->post('pay.php?order=' . $o9['order_no'], ['action' => 'cancel']);
    check('จ่ายแล้วกดยกเลิกก่อนผลมาถึง → ไม่ยกเลิก และได้ไฟล์', $status($o9) === 'paid' && Shop::owns($wId, (int) $products[2]['id']));
    $o10 = new_order($w, $products[3]);
    $w->post('pay.php?order=' . $o10['order_no'], ['action' => 'promptpay']);
    $w->get('pay.php?order=' . $o10['order_no']);
    $w->post('pay.php?order=' . $o10['order_no'], ['action' => 'cancel']);
    $api->markAsPaid($attempt($o10)['charge_id']);
    $cron();
    check('ยกเลิกแล้วจึงจ่าย และไม่มี webhook → cron ขึ้นให้คืนเงิน', $status($o10) === 'cancelled' && $attempt($o10)['status'] === 'duplicate');
    $admin->get('admin/?tab=orders');
    check('แอดมินเห็นรายการที่ต้องคืนเงิน', str_contains($admin->body, $attempt($o10)['charge_id']) && str_contains($admin->body, 'ต้องคืนเงิน'));
    $foreign = $api->createCharge(['amount' => 5000, 'currency' => 'thb', 'card' => 'tokn_test_ok', 'metadata' => ['order_id' => $o10['id'], 'order_no' => 'OTHER-1']])['id'];
    $fake("/_test/old/$foreign");
    $cron();
    check('charge ของระบบอื่นในบัญชี Opn เดียวกัน → ไม่แตะ', !Payments::attemptByCharge($foreign));
    $fake('/_test/down?on=1');
    $out = $cron();
    $fake('/_test/down');
    check('Opn ล่ม → cron แจ้ง error ไม่ล้ม', str_starts_with($out, '2 '), $out);

    echo "ตัดบัตรแล้วไม่รู้ผล\n";
    $x = new Client();
    $xId = register_user($x, "hold$stamp@example.com");
    $o11 = new_order($x, $products[0]);
    $o11Url = 'pay.php?order=' . $o11['order_no'];
    $taken = fn(array $o) => array_values(array_filter(json_decode(file_get_contents($stateFile), true)['charges'], fn($c) => $c['paid'] && ($c['metadata']['order_no'] ?? '') === $o['order_no']));
    $x->post($o11Url, ['action' => 'card', 'omiseToken' => 'tokn_test_lost']);
    $x->follow();
    check('คำตอบหาย → บอกว่ายังไม่ทราบผลและอย่าจ่ายซ้ำ ไม่บอกให้ลองใหม่', str_contains($x->body, 'กรุณาอย่าจ่ายซ้ำ') && !str_contains($x->body, 'กรุณาลองใหม่') && noPhpErrors($x));
    check('ไม่มีปุ่มจ่ายและปุ่มยกเลิกระหว่างรอผล', !str_contains($x->body, 'id="card-btn"') && !str_contains($x->body, 'PromptPay QR') && !str_contains($x->body, 'value="cancel"'));
    $csrf = (clone $x)->get('contact.php')->csrf();
    foreach (['card', 'promptpay', 'cancel'] as $act) $x->post($o11Url, ['action' => $act, 'omiseToken' => 'tokn_test_ok', '_csrf' => $csrf], false);
    check('ส่งคำสั่งซ้ำจากแท็บอื่น → ไม่ตัดเงินเพิ่ม ไม่ยกเลิก', $csrf !== '' && count($taken($o11)) === 1 && !$attempt($o11) && $status($o11) === 'pending', (string) count($taken($o11)));
    $fake('/_test/old/' . $taken($o11)[0]['id']);
    $cron();
    $x->get($o11Url);
    check('cron พบเงินที่ตัดไปแล้ว → หน้าเดิมพาไปหน้าไฟล์', $status($o11) === 'paid' && str_contains((string) $x->location, 'purchases.php') && Shop::owns($xId, (int) $products[0]['id']));
    $o12 = new_order($x, $products[1]);
    check('คำสั่งซื้ออื่นยังจ่ายได้ตามปกติ', str_contains($x->body, 'id="card-btn"'));
    $x->post('pay.php?order=' . $o12['order_no'], ['action' => 'card', 'omiseToken' => 'tokn_test_500']);
    $x->follow();
    check('Opn ตอบ 5xx → ถือว่ายังไม่ทราบผล', $x->status === 200 && str_contains($x->body, 'กรุณาอย่าจ่ายซ้ำ') && noPhpErrors($x) && $status($o12) === 'pending');
    check('รู้แน่ว่าไม่ได้ตัด → ไม่พัก', !Payments::holdCard(new OmiseApiError('declined', 'x', 400), 'p') && !Payments::holdCard(new InvalidArgumentException('x'), 'p') && !Payments::cardOnHold('p'));
    Payments::holdCard(new RuntimeException('timeout'), 'p');
    $held = Payments::cardOnHold('p');
    $_SESSION['card_hold']['p'] -= 600;
    check('ครบ 10 นาที → จ่ายใหม่ได้', $held && !Payments::cardOnHold('p'));

    echo "สั่งและจ่ายไฟล์เดิมซ้ำ\n";
    $r = new Client();
    $rId = register_user($r, "again$stamp@example.com");
    $count = fn() => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE buyer_id = $rId")->fetchColumn();
    [$p0, $p1, $p2] = $products;
    $add = function (array $p) use ($r): void {
        $u = 'product.php?slug=' . rawurlencode($p['slug']);
        $r->get($u)->post($u, ['action' => 'add_to_cart']);
    };
    $o13 = new_order($r, $p0);
    $add($p0);
    $add($p1);
    $r->get('checkout.php');
    $to = (string) $r->location;
    $r->follow();
    check('สั่งไฟล์ที่ยังค้างชำระ → พาไปจ่ายคำสั่งซื้อเดิม ไม่สร้างใหม่', str_contains($to, $o13['order_no']) && $count() === 1 && str_contains($r->body, 'ยังไม่ได้ชำระอยู่แล้ว') && noPhpErrors($r));
    $r->get('cart.php');
    check('ไฟล์อื่นยังอยู่ในตะกร้า', str_contains($r->body, e($p1['title'])) && !str_contains($r->body, e($p0['title'])));
    $r->get('checkout.php')->post('checkout.php', ['accept' => 1]);
    $o14 = $pdo->query("SELECT * FROM orders WHERE buyer_id = $rId ORDER BY id DESC LIMIT 1")->fetch();
    check('ไฟล์ที่ไม่ค้าง → สั่งซื้อได้ตามปกติ', $count() === 2 && (int) $o14['total_satang'] === (int) $p1['price_satang']);
    // คำสั่งซื้อที่สองของไฟล์เดียวกัน (สั่งพร้อมกันจากสองเครื่อง) เปิด QR ไว้ทั้งคู่
    $o15 = Shop::createOrder($rId, [$p0, $p2], ['name' => '', 'tax_id' => '', 'address' => '']);
    foreach ([$o13, $o15] as $o) $r->get('pay.php?order=' . $o['order_no'])->post('pay.php?order=' . $o['order_no'], ['action' => 'promptpay']);
    $api->markAsPaid($attempt($o13)['charge_id']);
    $r->get('pay.php?order=' . $o13['order_no']);
    $r->get('pay.php?order=' . $o15['order_no']);
    check('มีไฟล์แล้ว → หน้าชำระเงินไม่รับเงินซ้ำ แต่ยกเลิกได้', str_contains($r->body, 'จึงไม่ต้องจ่ายอีก') && !str_contains($r->body, 'class="qr-img"') && !str_contains($r->body, 'id="card-btn"') && str_contains($r->body, 'value="cancel"') && noPhpErrors($r));
    $r->post('pay.php?order=' . $o15['order_no'], ['action' => 'card', 'omiseToken' => 'tokn_test_ok']);
    check('ส่งคำสั่งจ่ายตรง ๆ → ไม่ตัดเงิน', $status($o15) === 'pending' && count($taken($o15)) === 0);
    $api->markAsPaid($attempt($o15)['charge_id']);
    $r->get('pay.php?order=' . $o15['order_no']);
    $r->follow();
    check('ยังสแกน QR เก่าจนจ่ายซ้ำ → บอกลูกค้าเรื่องคืนเงิน', $status($o15) === 'paid' && str_contains($r->body, 'ติดต่อเรื่องคืนเงิน'));
    $repeat = fn(array $o) => array_values(array_filter(Shop::repeatPurchases(), fn($x) => (int) $x['order_id'] === (int) $o['id']));
    check('ขึ้นเฉพาะไฟล์ที่ซ้ำ', count($repeat($o15)) === 1 && $repeat($o15)[0]['title'] === $p0['title'] && !$repeat($o13));
    $admin->get('admin/?tab=orders');
    check('แอดมินเห็นและคืนเงินได้', str_contains($admin->body, 'จ่ายซื้อไฟล์เดิมซ้ำ') && str_contains($admin->body, $o15['order_no']) && str_contains($admin->body, 'มีไฟล์อื่นที่ไม่ซ้ำด้วย') && noPhpErrors($admin));
    $sid = (int) $p0['seller_id'];
    $pdo->exec("UPDATE orders SET paid_at = NOW() - INTERVAL 60 DAY WHERE id IN ({$o13['id']}, {$o15['id']})");
    $ready = fn() => array_merge([], ...array_column(Payouts::eligible(), 'item_ids'));
    $itemOf = fn(array $o, array $p) => (int) $pdo->query("SELECT id FROM order_items WHERE order_id = {$o['id']} AND product_id = {$p['id']}")->fetchColumn();
    $bal = Payouts::balances($sid);
    check('พักเงินผู้ขายเฉพาะรายการที่ซ้ำ', !in_array($itemOf($o15, $p0), $ready(), true) && in_array($itemOf($o15, $p2), $ready(), true)
        && $bal['repeat'] === (int) $pdo->query('SELECT seller_net_satang FROM order_items WHERE id = ' . $itemOf($o15, $p0))->fetchColumn(), json_encode($bal));
    $admin->post('admin/', ['action' => 'order_refund', 'tab' => 'orders', 'id' => $o15['id']]);
    check('คืนเงินแล้ว → หายจากรายการ ลูกค้ายังมีไฟล์จากคำสั่งซื้อแรก', $status($o15) === 'refunded' && !$repeat($o15) && Shop::owns($rId, (int) $p0['id']) && !Shop::owns($rId, (int) $p2['id']));
    $o16 = Shop::createOrder($rId, [$p0], ['name' => '', 'tax_id' => '', 'address' => '']);
    Shop::markPaid((int) $o16['id'], 'mock', "again$stamp", 'card', null);
    Shop::refundOrder((int) $o13['id']);
    check('คืนเงินอันแรกแทน → ยังมีไฟล์จากอันที่สอง และไม่ขึ้นให้คืนอีก', Shop::owns($rId, (int) $p0['id']) && !$repeat($o16));

    $badKey = new OmiseClient(['public_key' => 'pkey_x', 'secret_key' => 'bad', 'api_base' => FAKE, 'timeout' => 5]);
    try { $badKey->retrieveCharge($qr['charge_id']); $authErr = false; } catch (OmiseApiError $ex) { $authErr = $ex->omiseCode === 'authentication_failure'; }
    check('คีย์ผิด → OmiseApiError authentication_failure', $authErr);
    check('ทุกคำขอระบุเวอร์ชัน API', !array_filter($fake('/_test/log'), fn($l) => str_contains($l, 'key=skey') && !str_contains($l, 'v=2019-05-29')));
    $liveKey = new OmiseClient(['public_key' => 'pkey_x', 'secret_key' => 'skey_live_x', 'api_base' => FAKE, 'timeout' => 5]);
    try { $liveKey->markAsPaid($qr['charge_id']); $blocked = false; } catch (RuntimeException) { $blocked = true; }
    check('คีย์จริง (live) ใช้ปุ่มจำลองจ่ายไม่ได้', $blocked);
    [, $perr] = Shop::validateProduct(['title' => 'ทดสอบราคา', 'category_id' => 1, 'description' => str_repeat('ก', 40), 'price' => '15', 'license_type' => 'single_business']);
    check('ราคาสินค้าต่ำกว่า 20 บาทถูกปฏิเสธ (ขั้นต่ำของ Opn)', isset($perr['price']));

    echo "เพดานยอดต่อครั้ง\n";
    $big = $products[0];
    $rich = new Client();
    register_user($rich, "cap$stamp@example.com");
    $rich->get('product.php?slug=' . rawurlencode($big['slug']));
    $rich->post('product.php?slug=' . rawurlencode($big['slug']), ['action' => 'add_to_cart']);
    $pdo->exec("UPDATE products SET price_satang = 15000001 WHERE id = {$big['id']}");
    try {
        $rich->get('checkout.php');
        check('ยอดเกิน 150,000 บาท → กลับไปตะกร้า ไม่สร้างคำสั่งซื้อ', $rich->status === 302 && str_contains((string) $rich->location, 'cart.php') && str_contains($rich->follow()->body, '150,000 บาทต่อครั้ง'));
        $pdo->exec("UPDATE products SET price_satang = 15000000 WHERE id = {$big['id']}");
        $rich->get('checkout.php');
        check('ยอด 150,000 บาทพอดี → สั่งซื้อได้', $rich->status === 200);
    } finally {
        $pdo->exec("UPDATE products SET price_satang = {$big['price_satang']} WHERE id = {$big['id']}");
    }
} finally {
    foreach ($procs as $p) { proc_terminate($p); proc_close($p); }
    dev_delete_users($testUsers);
    $pdo->exec("DELETE FROM payment_events WHERE event_id LIKE '%$stamp'");
    outbox_cleanup($mailMark);
    @unlink($stateFile);
    $pdo->exec("UPDATE products p SET sales_count = (SELECT COUNT(*) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = p.id AND o.status = 'paid')");
}
finish();
