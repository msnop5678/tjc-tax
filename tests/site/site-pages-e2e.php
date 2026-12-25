<?php
// ทดสอบ: หน้า 404/500, security headers, เกี่ยวกับเรา, ฟอร์มติดต่อเรา (+ honeypot, จำกัดต่อ IP, แจ้งแอดมิน), กล่องข้อความแอดมิน
// รัน: php tests/site/site-pages-e2e.php  (ต้องเปิด Apache + MySQL)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$mark = outbox_mark();
$msgMark = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM contact_messages')->fetchColumn();
$testUsers = [];

try {
    echo "หน้า error + headers\n";
    $g = new Client();
    $g->get("no-such-page-$stamp");
    check('URL ที่ไม่มี → 404 หน้าของเว็บ', $g->status === 404 && str_contains($g->body, 'ไม่พบหน้าที่ต้องการ') && str_contains($g->body, 'noindex'), (string) $g->status);
    $g->get('accountant.php?slug=nope-' . $stamp);
    check('slug ที่ไม่มี → 404', $g->status === 404 && str_contains($g->body, 'กลับหน้าแรก'));
    $g->get('');
    check('security headers', $g->header('X-Content-Type-Options') === 'nosniff' && $g->header('X-Frame-Options') === 'SAMEORIGIN' && $g->header('Referrer-Policy') !== null);
    check('ยังไม่บังคับ https บนเครื่องพัฒนา', $g->status === 200);
    $g->get('assets/css/');
    check('ไม่เปิดให้ดูรายการไฟล์ในโฟลเดอร์', $g->status === 403 || $g->status === 404, (string) $g->status);
    foreach (['about.php' => 'เกี่ยวกับ', 'contact.php' => 'ส่งข้อความ'] as $p => $txt) {
        $g->get($p);
        check("$p โหลดได้", $g->status === 200 && str_contains($g->body, $txt) && noPhpErrors($g));
    }
    check('footer มีลิงก์เกี่ยวกับเรา/ติดต่อเรา', str_contains($g->body, 'about.php') && str_contains($g->body, 'contact.php'));

    // หน้า 500: เรียก error_page(500) ผ่าน CLI (ไม่ต้องทำให้เว็บพังจริง)
    $tmp = tempnam(sys_get_temp_dir(), 'e500') . '.php';
    file_put_contents($tmp, '<?php require ' . var_export(APP_ROOT . '/src/bootstrap.php', true) . '; error_page(500);');
    $out = shell_exec('"' . PHP_BINARY . '" "' . $tmp . '"');
    @unlink($tmp);
    check('หน้า 500 แสดงข้อความสุภาพ', str_contains((string) $out, 'ระบบขัดข้องชั่วคราว') && !str_contains((string) $out, 'Fatal'));

    echo "Google Analytics + แบนเนอร์คุกกี้\n";
    $g->get('');
    if ($GLOBALS['config']['analytics']['ga_id'] === '') {
        check('ไม่ได้ตั้ง GA → ไม่มีแบนเนอร์ / ไม่มีสคริปต์ GA', !str_contains($g->body, 'cookie-banner') && !str_contains($g->body, 'googletagmanager'));
    }
    // เปิด GA ผ่าน env แล้ว render หน้าด้วย CLI (ไม่ต้องแก้ config ของ Apache)
    $render = function (string $page) {
        $tmp = tempnam(sys_get_temp_dir(), 'ga') . '.php';
        file_put_contents($tmp, '<?php $_SERVER["REQUEST_URI"] = "/' . $page . '"; $_SERVER["SCRIPT_NAME"] = "/' . $page . '"; chdir(' . var_export(APP_ROOT . '/public', true) . '); require ' . var_export(APP_ROOT . '/public/' . $page, true) . ';');
        $out = (string) shell_exec('set GA_MEASUREMENT_ID=G-TEST12345&& "' . PHP_BINARY . '" "' . $tmp . '"');
        @unlink($tmp);
        return $out;
    };
    $home = $render('index.php');
    check('ตั้ง GA → มีแบนเนอร์ (ซ่อนไว้จน JS ตัดสิน) + consent.js', str_contains($home, 'id="cookie-banner"') && str_contains($home, 'data-ga="G-TEST12345"') && str_contains($home, 'js/consent.js') && str_contains($home, 'data-cookie-settings'));
    check('ไม่โหลด GA ก่อนได้รับความยินยอม (ไม่มี gtag ใน HTML)', !str_contains($home, 'googletagmanager'));
    $priv = $render('privacy.php');
    check('นโยบายความเป็นส่วนตัวระบุ Google Analytics เมื่อเปิดใช้', str_contains($priv, '_ga') && str_contains($priv, 'วิเคราะห์สถิติการใช้งานเว็บไซต์'));

    echo "ฟอร์มติดต่อเรา\n";
    $c = new Client();
    $c->get('contact.php');
    $c->post('contact.php', ['topic' => 'general', 'name' => '', 'email' => 'bad', 'message' => 'สั้น']);
    check('ข้อมูลไม่ครบ → แจ้ง error ไม่บันทึก', $c->status === 200 && str_contains($c->body, 'กรุณากรอกชื่อ') && str_contains($c->body, 'อีเมลไม่ถูกต้อง') && str_contains($c->body, 'กรุณายินยอม'));
    $c->post('contact.php', ['topic' => 'general', 'name' => 'บอท', 'email' => 'bot@example.com', 'message' => 'spam spam spam', 'consent' => 1, 'website' => 'http://spam']);
    check('honeypot → ทำเหมือนสำเร็จแต่ไม่บันทึก', $c->status === 302 && !$pdo->query("SELECT 1 FROM contact_messages WHERE id > $msgMark AND name = 'บอท'")->fetchColumn());

    $admin = new Client();
    $adminEmail = "cadmin$stamp@example.com";
    $admin->get('register.php');
    test_register($admin, ['display_name' => 'แอดมินทดสอบ', 'email' => $adminEmail, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $adminId = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($adminEmail))->fetchColumn();
    $testUsers[] = $adminId;
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $adminId");
    $admin->get('contact.php');
    check('มีข้อความแจ้งเตือนค้างอยู่ → ฟอร์มยังเติมอีเมลให้ ไม่มี PHP warning', str_contains($admin->body, 'class="alert-msg"') && str_contains($admin->body, 'value="' . $adminEmail . '"') && noPhpErrors($admin));

    $c->get('contact.php');
    $c->post('contact.php', ['topic' => 'refund', 'name' => "ลูกค้า $stamp", 'email' => "cust$stamp@example.com", 'phone' => '081-234-5678',
        'message' => "ขอคืนเงินคำสั่งซื้อ <b>$stamp</b> ไฟล์เปิดไม่ได้", 'consent' => 1]);
    check('ส่งข้อความสำเร็จ → redirect ไปหน้าขอบคุณ', $c->status === 302 && str_contains((string) $c->location, 'sent=1'));
    $row = $pdo->query("SELECT * FROM contact_messages WHERE id > $msgMark AND name = " . $pdo->quote("ลูกค้า $stamp"))->fetch();
    check('บันทึกข้อความ + IP + สถานะ new', $row && $row['topic'] === 'refund' && $row['status'] === 'new' && $row['ip'] !== '');
    $mail = $pdo->query("SELECT * FROM email_outbox WHERE id > $mark AND template = 'contact_new_admin' AND to_email = " . $pdo->quote($adminEmail))->fetch();
    check('แจ้งอีเมลถึงแอดมิน', (bool) $mail && str_contains($mail['subject'], 'ขอคืนเงิน'));
    check('อีเมล escape HTML ของผู้ส่ง', $mail && !str_contains($mail['html'], "<b>$stamp</b>"));
    $c->get('contact.php?sent=1');
    check('หน้าขอบคุณ', str_contains($c->body, 'ส่งข้อความเรียบร้อย'));

    echo "กล่องข้อความแอดมิน\n";
    $c->get('admin/messages.php');
    check('ยังไม่ล็อกอิน → ไปหน้า login', $c->status === 302 && str_contains((string) $c->location, 'login.php'));
    $u = new Client();
    $u->get('register.php');
    test_register($u, ['display_name' => 'ผู้ใช้ทั่วไป', 'email' => "cuser$stamp@example.com", 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $testUsers[] = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote("cuser$stamp@example.com"))->fetchColumn();
    $u->get('admin/messages.php');
    check('ผู้ใช้ทั่วไปเข้าไม่ได้ (404)', $u->status === 404, (string) $u->status);
    $admin->get('admin/messages.php');
    check('แอดมินเห็นข้อความ (escape แล้ว)', $admin->status === 200 && str_contains($admin->body, "ลูกค้า $stamp") && str_contains($admin->body, '&lt;b&gt;') && noPhpErrors($admin));
    check('เมนูแอดมินมีตัวนับข้อความ', str_contains($admin->body, 'ข้อความติดต่อ'));
    $admin->post('admin/messages.php', ['id' => $row['id'], 'action' => 'done']);
    check('ทำเครื่องหมายจัดการแล้ว', $pdo->query("SELECT status FROM contact_messages WHERE id = {$row['id']}")->fetchColumn() === 'done');
    $admin->get('admin/messages.php?show=done');
    check('ย้ายไปแท็บจัดการแล้ว', str_contains($admin->body, "ลูกค้า $stamp"));

    echo "จำกัดต่อ IP\n";
    $ip = $row['ip'];
    $have = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE ip = " . $pdo->quote($ip) . " AND created_at > NOW() - INTERVAL 1 HOUR")->fetchColumn();
    $ins = $pdo->prepare("INSERT INTO contact_messages (name, topic, message, ip) VALUES (?, 'general', 'flood test', ?)");
    for ($i = $have; $i < 5; $i++) $ins->execute(["flood $stamp", $ip]);
    $c->get('contact.php');
    $c->post('contact.php', ['topic' => 'general', 'name' => "เกิน $stamp", 'email' => "x$stamp@example.com", 'message' => 'ข้อความที่ 6 ภายในชั่วโมง', 'consent' => 1]);
    check('ครบ 5 ข้อความ/ชม. → ถูกปฏิเสธ', $c->status === 200 && str_contains($c->body, 'ส่งข้อความบ่อยเกินไป'));
} finally {
    $pdo->exec("DELETE FROM contact_messages WHERE id > $msgMark");
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
}
finish();
