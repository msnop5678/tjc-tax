<?php
// ทดสอบระบบอีเมล: SMTP client กับเซิร์ฟเวอร์ปลอม + การแจ้งเตือนผ่าน HTTP จริง
// รัน: php tests/site/email-e2e.php  (ต้องเปิด Apache, MAIL_DRIVER=log, มีข้อมูลตัวอย่าง)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$testUsers = [];
$testEmails = [];
$tmp = sys_get_temp_dir() . "/mail-e2e-$stamp";
mkdir($tmp);
$startOutboxId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM email_outbox')->fetchColumn();

$outbox = function (string $to, ?string $template = null) use ($pdo): array {
    $sql = 'SELECT * FROM email_outbox WHERE to_email = ?' . ($template ? ' AND template = ?' : '') . ' ORDER BY id';
    $st = $pdo->prepare($sql);
    $st->execute($template ? [$to, $template] : [$to]);
    return $st->fetchAll();
};
function start_fake_smtp(int $port, string $out, bool $rejectAuth = false)
{
    $cmd = [PHP_BINARY, __DIR__ . '/../support/fake-smtp.php', (string) $port, $out];
    if ($rejectAuth) $cmd[] = 'reject-auth';
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fgets($pipes[1]);   // รอ READY
    return [$p, $pipes];
}
function register_user(Client $c, string $email, string $name): int
{
    global $pdo, $testUsers, $testEmails;
    $c->get('register.php');
    test_register($c, ['display_name' => $name, 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    $testEmails[] = $email;
    return $id;
}

try {
    echo "SMTP client\n";
    $out = "$tmp/smtp1.txt";
    [$proc] = start_fake_smtp(2525, $out);
    $smtp = new SmtpTransport(['host' => '127.0.0.1', 'port' => 2525, 'encryption' => 'none', 'username' => 'user@x.com', 'password' => 'p@ss', 'timeout' => 5]);
    $smtp->send('no-reply@acctmarket.local', 'AcctMarket', 'buyer@example.com', 'คุณสมชาย', 'ชำระเงินสำเร็จ ✓', "<p>.บรรทัดขึ้นต้นด้วยจุด</p>", ".บรรทัดขึ้นต้นด้วยจุด\nบรรทัดสอง");
    proc_close($proc);
    $log = file_get_contents($out);
    check('ส่งผ่าน SMTP สำเร็จ (AUTH LOGIN → MAIL → RCPT → DATA → QUIT)', str_contains($log, 'AUTH-USER: user@x.com') && str_contains($log, 'AUTH-PASS: p@ss') && str_contains($log, 'C: QUIT'));
    [$hdrs, $body] = explode("\r\n\r\n", explode("=====DATA=====\n", $log)[1], 2);
    $subj = preg_match('/^Subject: (.+)$/m', $hdrs, $m) ? iconv_mime_decode(trim($m[1]), 0, 'UTF-8') : '';
    check('หัวเรื่องภาษาไทยเข้ารหัสถูกต้อง', $subj === 'ชำระเงินสำเร็จ ✓', $subj);
    check('ชื่อผู้รับภาษาไทยเข้ารหัส', preg_match('/^To: =\?UTF-8\?B\?.+\?= <buyer@example.com>/m', $hdrs) === 1);
    preg_match_all('/Content-Type: (text\/\w+); charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+\/=\r\n]+)/', $body, $parts, PREG_SET_ORDER);
    $decoded = array_map(fn($p) => base64_decode(str_replace(["\r", "\n"], '', $p[2])), $parts);
    check('มีทั้ง text/plain และ text/html', count($parts) === 2 && $parts[0][1] === 'text/plain' && $parts[1][1] === 'text/html');
    check('เนื้อหาภาษาไทยถอดรหัสได้ครบ', ($decoded[0] ?? '') === ".บรรทัดขึ้นต้นด้วยจุด\nบรรทัดสอง");

    [$proc] = start_fake_smtp(2526, "$tmp/smtp2.txt", true);
    $bad = new SmtpTransport(['host' => '127.0.0.1', 'port' => 2526, 'encryption' => 'none', 'username' => 'u', 'password' => 'wrong', 'timeout' => 5]);
    try { $bad->send('a@b.co', '', 'c@d.co', '', 's', 'h', 't'); $threw = false; } catch (RuntimeException $ex) { $threw = str_contains($ex->getMessage(), '535'); }
    proc_close($proc);
    check('รหัสผ่าน SMTP ผิด → แจ้ง error 535', $threw);
    check('log ไม่แสดงรหัสผ่าน', !str_contains(implode("\n", $bad->lastLog()), base64_encode('wrong')));
    try { SmtpTransport::buildMessage('a@b.co', '', "x@y.co\r\nBcc: evil@z.co", '', 's', 'h', 't'); $inj = false; } catch (InvalidArgumentException) { $inj = true; }
    check('กัน header injection ในที่อยู่อีเมล', $inj);

    echo "คิวและการลองใหม่\n";
    $GLOBALS['config']['mail']['driver'] = 'smtp';
    $GLOBALS['config']['mail']['smtp'] = ['host' => '127.0.0.1', 'port' => 2599, 'encryption' => 'none', 'username' => '', 'password' => '', 'timeout' => 2];
    $qEmail = "queue$stamp@example.com";
    $testEmails[] = $qEmail;
    $qid = Mail::queue($qEmail, 'ทดสอบ', 'welcome');
    $row = $pdo->query("SELECT * FROM email_outbox WHERE id = $qid")->fetch();
    check('ส่งไม่ได้ → ยังอยู่ในคิว พร้อมเหตุผล และเลื่อนเวลาลองใหม่', $row['status'] === 'queued' && (int) $row['attempts'] === 1 && $row['last_error'] && strtotime($row['send_after']) > time());
    $pdo->exec("UPDATE email_outbox SET attempts = 4, send_after = NOW() WHERE id = $qid");
    Mail::processQueue();
    check('ลองครบ 5 ครั้ง → failed', $pdo->query("SELECT status FROM email_outbox WHERE id = $qid")->fetchColumn() === 'failed');
    [$proc] = start_fake_smtp(2527, "$tmp/smtp3.txt");
    $GLOBALS['config']['mail']['smtp']['port'] = 2527;
    $pdo->exec("UPDATE email_outbox SET status = 'queued', attempts = 0, send_after = NOW() WHERE id = $qid");
    $r = Mail::processQueue();
    proc_close($proc);
    check('เซิร์ฟเวอร์กลับมา → worker ส่งสำเร็จ', $pdo->query("SELECT status FROM email_outbox WHERE id = $qid")->fetchColumn() === 'sent' && $r['sent'] >= 1);
    check('ส่งไปแล้วไม่ส่งซ้ำ', Mail::deliver($qid) === false);
    $GLOBALS['config']['mail']['driver'] = 'log';

    echo "สมัครสมาชิก + ลืมรหัสผ่าน (ผ่านเว็บ, driver=log)\n";
    $u = new Client();
    $email = "mail$stamp@example.com";
    $uid = register_user($u, $email, 'ผู้ใช้ <b>ทดสอบ</b>');
    $w = $outbox($email, 'welcome');
    check('สมัครแล้วได้อีเมลต้อนรับ (status sent)', count($w) === 1 && $w[0]['status'] === 'sent');
    check('ชื่อที่มี HTML ถูก escape ในอีเมล', str_contains($w[0]['html'], '&lt;b&gt;ทดสอบ') && !str_contains($w[0]['html'], '<b>ทดสอบ'));
    check('มีไฟล์ .eml ใน storage/mail', is_file(APP_ROOT . '/storage/mail/' . sprintf('%06d', $w[0]['id']) . '-welcome.eml'));
    check('ลิงก์ในอีเมลเป็น URL เต็ม', str_contains($w[0]['html'], 'href="http://localhost/tax-calculator.php"'));
    check('มีเนื้อหาแบบข้อความล้วน', str_contains($w[0]['text_body'], 'คำนวณและวางแผนภาษี'));

    $g = new Client();
    $g->get('forgot-password.php');
    $g->post('forgot-password.php', ['email' => "nobody$stamp@example.com"]);
    $msgUnknown = str_contains($g->body, 'ถ้ามีบัญชีที่ใช้อีเมล');
    check('อีเมลที่ไม่มีในระบบ: ตอบข้อความเดียวกัน ไม่ส่งอีเมล', $msgUnknown && !$outbox("nobody$stamp@example.com"));
    $g->get('forgot-password.php');
    $g->post('forgot-password.php', ['email' => strtoupper($email)]);
    $rs = $outbox($email, 'password_reset');
    check('อีเมลที่มีในระบบ (ตัวพิมพ์ใหญ่ก็ได้): ส่งลิงก์รีเซ็ต', count($rs) === 1);
    preg_match('/reset-password\.php\?token=([a-f0-9]{64})/', $rs[0]['html'] ?? '', $m);
    $token = $m[1] ?? '';
    check('ฐานข้อมูลเก็บแค่ hash ของ token', $token && !$pdo->query("SELECT 1 FROM password_resets WHERE token_hash = " . $pdo->quote($token))->fetchColumn()
        && $pdo->query("SELECT 1 FROM password_resets WHERE token_hash = " . $pdo->quote(hash('sha256', $token)))->fetchColumn());

    $r = new Client();
    $r->get('reset-password.php?token=' . str_repeat('a', 64));
    check('token ปลอม → ลิงก์ไม่ถูกต้อง', str_contains($r->body, 'ลิงก์นี้ไม่ถูกต้อง'));
    $r->get("reset-password.php?token=$token");
    $r->post('reset-password.php', ['token' => $token, 'password' => 'newpass99', 'password_confirm' => 'nomatch']);
    check('รหัสผ่านไม่ตรงกัน → แจ้ง error', str_contains($r->body, 'รหัสผ่านไม่ตรงกัน'));
    $r->post('reset-password.php', ['token' => $token, 'password' => 'newpass99', 'password_confirm' => 'newpass99']);
    check('ตั้งรหัสผ่านใหม่สำเร็จ → เข้าสู่ระบบให้อัตโนมัติ', $r->status === 302 && str_contains((string) $r->location, 'account/'));
    $r2 = new Client();
    $r2->get("reset-password.php?token=$token");
    check('ใช้ลิงก์ซ้ำไม่ได้', str_contains($r2->body, 'ลิงก์นี้ไม่ถูกต้อง'));
    check('รหัสใหม่ใช้ได้ / รหัสเดิมใช้ไม่ได้', Auth::attempt($email, 'newpass99') === $uid && Auth::attempt($email, 'password123') === null);
    $pdo->exec("UPDATE password_resets SET created_at = NOW() WHERE user_id = $uid");
    for ($i = 0; $i < 4; $i++) PasswordReset::request($email);
    check('ขอรีเซ็ตได้ไม่เกิน 3 ครั้ง/ชั่วโมง', count($outbox($email, 'password_reset')) === 3);

    echo "คำขอติดต่อ\n";
    $acc = $pdo->query("SELECT a.*, u.email FROM accountant_profiles a JOIN users u ON u.id = a.user_id WHERE u.email = 'demo3@example.com'")->fetch();
    $before = count($outbox('demo3@example.com', 'lead_new'));
    $g->get('accountant.php?slug=' . rawurlencode($acc['slug']) . '&from=tax');
    $g->post('accountant.php?slug=' . rawurlencode($acc['slug']), ['action' => 'lead', 'source' => 'tax_calculator', 'name' => "ลูกค้า<script>$stamp", 'phone' => '0812345678', 'message' => "ขอใบเสนอราคา\nทำบัญชีรายเดือน", 'consent' => 1]);
    $leads = $outbox('demo3@example.com', 'lead_new');
    $last = end($leads);
    check('นักบัญชีได้อีเมลแจ้งคำขอใหม่', count($leads) === $before + 1 && str_contains($last['html'], '0812345678'));
    check('ระบุว่ามาจากโปรแกรมคำนวณภาษี', str_contains($last['html'], 'โปรแกรมคำนวณภาษี'));
    check('ชื่อลูกค้าที่มี <script> ถูก escape', !str_contains($last['html'], '<script>') && str_contains($last['html'], '&lt;script&gt;'));
    $pdo->exec("DELETE FROM leads WHERE name LIKE '%$stamp%'");

    echo "ซื้อขาย\n";
    $prod = $pdo->query("SELECT p.*, u.email seller_email FROM products p JOIN users u ON u.id = p.seller_id WHERE p.status = 'approved' AND p.price_satang > 0 ORDER BY p.id LIMIT 1")->fetch();
    $sellerBefore = count($outbox($prod['seller_email'], 'order_sold_seller'));
    $b = new Client();
    $bEmail = "buy$stamp@example.com";
    register_user($b, $bEmail, 'ผู้ซื้ออีเมล');
    $pUrl = 'product.php?slug=' . rawurlencode($prod['slug']);
    $b->get($pUrl);
    $b->post($pUrl, ['action' => 'buy_now']);
    $b->follow();
    $b->post('checkout.php', ['accept' => 1]);
    check('สร้างคำสั่งซื้อแล้ว ยังไม่ส่งใบเสร็จก่อนจ่ายเงิน', !$outbox($bEmail, 'order_paid_buyer'));
    $orderNo = preg_match('/order=([A-Z0-9-]+)/', (string) $b->location, $m) ? $m[1] : '';
    $b->follow();
    $b->post('pay.php?order=' . $orderNo, ['action' => 'mock_pay', 'method' => 'promptpay']);
    $rcpt = $outbox($bEmail, 'order_paid_buyer');
    check('จ่ายแล้วผู้ซื้อได้ใบเสร็จทางอีเมล', count($rcpt) === 1 && str_contains($rcpt[0]['html'], $orderNo) && str_contains($rcpt[0]['html'], 'account/purchases.php'));
    $sold = $outbox($prod['seller_email'], 'order_sold_seller');
    check('ผู้ขายได้อีเมลแจ้งขายได้ พร้อมรายได้สุทธิ', count($sold) === $sellerBefore + 1 && str_contains(end($sold)['html'], 'รายได้สุทธิ'));
    $free = $pdo->query("SELECT p.*, u.email seller_email FROM products p JOIN users u ON u.id = p.seller_id WHERE p.status = 'approved' AND p.price_satang = 0 LIMIT 1")->fetch();
    $freeSellerBefore = count($outbox($free['seller_email'], 'order_sold_seller'));
    $fUrl = 'product.php?slug=' . rawurlencode($free['slug']);
    $b->get($fUrl);
    $b->post($fUrl, ['action' => 'buy_now']);
    $b->follow();
    $b->post('checkout.php', ['accept' => 1]);
    check('ของฟรี: ผู้ซื้อได้อีเมล แต่ไม่แจ้งผู้ขาย', count($outbox($bEmail, 'order_paid_buyer')) === 2 && count($outbox($free['seller_email'], 'order_sold_seller')) === $freeSellerBefore);
    $b->get($pUrl);
    $b->post($pUrl, ['action' => 'review', 'rating' => 4, 'comment' => 'ดีครับ']);
    $revMails = $outbox($prod['seller_email'], 'review_new');
    check('ผู้ขายได้อีเมลรีวิวใหม่', $revMails && str_contains(end($revMails)['html'], 'ดีครับ'));

    echo "ตรวจสินค้า\n";
    $s = new Client();
    $sEmail = "sell$stamp@example.com";
    $sid = register_user($s, $sEmail, 'ผู้ขายอีเมล');
    test_make_provider($sid);   // ลงขายได้เฉพาะนักบัญชีที่ยืนยันตัวตนแล้ว
    Shop::saveSellerAccount($sid, ['legal_name' => 'x', 'tax_id' => '1234567890121', 'bank_code' => 'SCB', 'bank_account' => '1234567890']);
    $csv = "$tmp/f.csv"; file_put_contents($csv, "a,b\n1,2\n");
    $png = "$tmp/s.png"; imagepng(imagecreatetruecolor(20, 20), $png);
    $adminEmails = ["adm$stamp@example.com"];
    $adminId = register_user(new Client(), $adminEmails[0], 'แอดมินอีเมล');
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $adminId");
    $adminBefore = count($outbox($adminEmails[0], 'product_submitted_admin'));
    $s->get('account/product-edit.php');
    $s->postMultipart('account/product-edit.php', ['title' => "สินค้าอีเมล $stamp", 'category_id' => $prod['category_id'], 'price' => '99',
        'description' => str_repeat('รายละเอียดสินค้าทดสอบ ', 3), 'license_type' => 'single_business', 'action' => 'submit'], ['file' => [$csv, 'f.csv'], 'images[0]' => [$png, 's.png']]);
    $np = $pdo->query("SELECT * FROM products WHERE seller_id = $sid")->fetch();
    check('ส่งตรวจ → แอดมินได้อีเมล', $np && count($outbox($adminEmails[0], 'product_submitted_admin')) === $adminBefore + 1);
    $a = new Client();
    $a->get('login.php');
    $a->post('login.php', ['email' => $adminEmails[0], 'password' => 'password123']);
    $a->get('admin/');
    $a->post('admin/', ['action' => 'reject', 'id' => $np['id'], 'reason' => 'ภาพตัวอย่างไม่ชัด']);
    $rej = $outbox($sEmail, 'product_rejected');
    check('ไม่อนุมัติ → ผู้ขายได้อีเมลพร้อมเหตุผล', count($rej) === 1 && str_contains($rej[0]['html'], 'ภาพตัวอย่างไม่ชัด'));
    $a->follow();
    $a->post('admin/', ['action' => 'reject', 'id' => $np['id'], 'reason' => 'ซ้ำ']);
    check('กดไม่อนุมัติซ้ำ → ไม่ส่งอีเมลซ้ำ', count($outbox($sEmail, 'product_rejected')) === 1);
    $pdo->exec("UPDATE products SET status = 'pending' WHERE id = {$np['id']}");
    $a->get('admin/');
    $a->post('admin/', ['action' => 'approve', 'id' => $np['id'], 'file' => Shop::newestFile((int) $np['id'])['id']]);
    check('อนุมัติ → ผู้ขายได้อีเมล', count($outbox($sEmail, 'product_approved')) === 1);

    echo "หน้าแอดมิน: อีเมล\n";
    $a->get('admin/?tab=emails');
    check('แท็บอีเมลโหลดได้ แสดงรายการ', $a->status === 200 && str_contains($a->body, $sEmail) && noPhpErrors($a));
    $eid = (int) $rej[0]['id'];
    $a->get("admin/?tab=emails&view=$eid");
    check('มีกรอบแสดงตัวอย่างอีเมล', str_contains($a->body, "admin/email.php?id=$eid"));
    $a->get("admin/email.php?id=$eid");
    check('ตัวอย่างอีเมลโหลดได้ + มี CSP', $a->status === 200 && str_contains($a->body, 'ภาพตัวอย่างไม่ชัด') && str_contains((string) $a->header('Content-Security-Policy'), "default-src 'none'"));
    $b->get("admin/email.php?id=$eid");
    check('ผู้ใช้ทั่วไปดูอีเมลในระบบไม่ได้ (404)', $b->status === 404);

    $failId = Mail::queue("fail$stamp@example.com", null, 'welcome');
    $testEmails[] = "fail$stamp@example.com";
    $pdo->exec("UPDATE email_outbox SET status = 'failed', last_error = 'test' WHERE id = $failId");
    $a->get('admin/?tab=emails&status=failed');
    $a->post('admin/', ['action' => 'mail_retry', 'id' => $failId, 'tab' => 'emails']);
    check('แอดมินกดส่งใหม่ได้', $pdo->query("SELECT status FROM email_outbox WHERE id = $failId")->fetchColumn() === 'sent');

    $out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(APP_ROOT . '/tools/cron/send-mail.php'));
    check('tools/cron/send-mail.php รันได้', str_contains((string) $out, 'ส่งสำเร็จ'));

    foreach (['login.php', 'forgot-password.php'] as $pg) {
        $g2 = new Client();
        $g2->get($pg);
        check("หน้า /$pg โหลดได้", $g2->status === 200 && noPhpErrors($g2));
    }
    check('หน้า login มีลิงก์ลืมรหัสผ่าน', str_contains((new Client())->get('login.php')->body, 'forgot-password.php'));
} finally {
    dev_delete_users($testUsers);
    // ลบอีเมลทั้งหมดที่เกิดระหว่างทดสอบ (รวมที่ส่งถึงบัญชีตัวอย่าง)
    foreach ($pdo->query("SELECT id, template FROM email_outbox WHERE id > $startOutboxId")->fetchAll() as $row) {
        @unlink(APP_ROOT . '/storage/mail/' . sprintf('%06d', $row['id']) . '-' . $row['template'] . '.eml');
    }
    $pdo->exec("DELETE FROM email_outbox WHERE id > $startOutboxId");
    array_map('unlink', glob("$tmp/*") ?: []);
    @rmdir($tmp);
    $pdo->exec("UPDATE products p SET sales_count = (SELECT COUNT(*) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = p.id AND o.status = 'paid'),
        rating_avg = (SELECT COALESCE(AVG(rating), 0) FROM reviews WHERE product_id = p.id), rating_count = (SELECT COUNT(*) FROM reviews WHERE product_id = p.id)");
}
finish();
