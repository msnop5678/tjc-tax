<?php
// ทดสอบ: ยืนยันตัวตน 2 ขั้น (รหัสทางอีเมล), บันทึกการกระทำแอดมิน, แจ้งเตือน error และ health.php
// เปิดเว็บด้วย php -S (พอร์ต 8090) แบบระบบจริง: APP_DEBUG=0 (บังคับแอดมิน 2FA อัตโนมัติ) โดยไม่กระทบ Apache
// รัน: php tests/accounts/security-e2e.php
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
$logDir = sys_get_temp_dir() . "/alerts-$stamp";
@mkdir($logDir);
$alertTo = "alert$stamp@example.com";

$env = ['APP_DEBUG' => '0', 'PAYMENT_PROVIDER' => 'mock', 'APP_TEST_HOOKS' => '1', 'ALERT_EMAIL' => $alertTo, 'ALERT_LOG_DIR' => $logDir, 'SITE_URL' => 'http://127.0.0.1:8090',
        ...test_server_env(8090)];
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:8090', __DIR__ . '/../app-router.php'], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pp, dirname(__DIR__, 2), $env);
for ($i = 0; $i < 50; $i++) { if (@file_get_contents(BASE . 'health.php') !== false) break; usleep(100000); }

$register = function (string $who) use ($pdo, $stamp, &$testUsers): array {
    $c = new Client();
    $email = "$who$stamp@example.com";
    $c->get('register.php');
    test_register($c, ['display_name' => "ทดสอบ $who", 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    return [$c, $id, $email];
};
$login = function (string $email): Client {
    $c = new Client();
    $c->get('login.php');
    $c->post('login.php', ['email' => $email, 'password' => 'password123']);
    return $c;
};
// รหัส 6 หลักล่าสุดที่ส่งไปที่อีเมลนี้ (เซิร์ฟเวอร์ทดสอบใช้ mail driver = log → storage/mail/*.eml; หัวเรื่องมีรหัส) แล้วลบไฟล์ทิ้ง
$codeFor = function (string $email): string {
    $files = array_filter(glob(APP_ROOT . '/storage/mail/*-login_code.eml') ?: [], fn($f) => str_contains((string) file_get_contents($f), "To: $email") || str_contains((string) file_get_contents($f), "<$email>"));
    usort($files, fn($x, $y) => filemtime($y) <=> filemtime($x) ?: strcmp($y, $x));
    $code = '';
    if ($files && preg_match('/^Subject: (.+)$/m', (string) file_get_contents($files[0]), $m) && preg_match('/\b(\d{6})\b/', iconv_mime_decode(trim($m[1]), 0, 'UTF-8'), $d)) $code = $d[1];
    foreach ($files as $f) @unlink($f);
    return $code;
};
$is2fa = fn(int $id) => (bool) $pdo->query("SELECT totp_enabled_at FROM users WHERE id = $id")->fetchColumn();
$audit = fn(string $where) => $pdo->query("SELECT * FROM admin_audit_log WHERE id > $auditMark AND $where ORDER BY id DESC LIMIT 1")->fetch();
$clearLocks = fn() => $pdo->exec("DELETE FROM login_attempts WHERE login LIKE '2fa#%'");

try {
    echo "แอดมินถูกบังคับใช้รหัสทางอีเมล (ระบบจริง)\n";
    [$admin, $aid, $aEmail] = $register('sec_adm');
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $aid");
    $admin->get('admin/');
    check('session ที่ไม่ได้กรอกรหัสจากอีเมล → ออกจากระบบ', $admin->status === 302 && str_contains((string) $admin->location, 'login.php'), $admin->status . ' ' . $admin->location);
    $c = $login($aEmail);
    check('รหัสผ่านถูก → ไปหน้ากรอกรหัส 6 หลัก', $c->status === 302 && str_contains((string) $c->location, 'login-2fa.php'));
    $code = $codeFor($aEmail);
    check('ส่งรหัส 6 หลักไปที่อีเมลที่ใช้ล็อกอิน', strlen($code) === 6, $code);
    $c->get('login-2fa.php');
    check('หน้ากรอกรหัสแสดงอีเมลแบบซ่อนบางส่วน', $c->status === 200 && str_contains($c->body, TwoFactor::maskEmail($aEmail)) && !str_contains($c->body, $aEmail) && noPhpErrors($c));
    $c->get('account/');
    check('ยังไม่ได้เข้าสู่ระบบจนกว่าจะกรอกรหัส', $c->status === 302 && str_contains((string) $c->location, 'login.php'));
    $c->get('login-2fa.php');
    $c->post('login-2fa.php', ['code' => $code === '000000' ? '111111' : '000000']);
    check('รหัสผิด → แจ้งเตือน', $c->status === 200 && str_contains($c->body, 'รหัสไม่ถูกต้อง'));
    $c->post('login-2fa.php', ['action' => 'resend']);
    check('ขอรหัสใหม่ถี่เกินไป → ให้รอ', str_contains($c->body, 'ขอรหัสใหม่ได้อีกครั้งใน'));
    $c->post('login-2fa.php', ['code' => chunk_split($code, 3, ' ')]);
    check('รหัสถูก (มีช่องว่างก็ได้) → เข้าสู่ระบบ', $c->status === 302 && $c->get('admin/')->status === 200);
    check('บันทึกการเข้าสู่ระบบของแอดมิน (2 ขั้น)', (bool) $audit("admin_id = $aid AND action = 'login' AND detail LIKE '%6 หลัก%'"));
    $c2 = $login($aEmail);
    $code2 = $codeFor($aEmail);
    $c2->get('login-2fa.php');
    $c2->post('login-2fa.php', ['code' => $code]);
    check('ใช้รหัสที่ใช้ไปแล้วซ้ำไม่ได้', $code !== $code2 ? ($c2->status === 200 && str_contains($c2->body, 'รหัสไม่ถูกต้อง')) : true);
    for ($i = 0; $i < 5; $i++) $c2->post('login-2fa.php', ['code' => '000000']);
    check('กรอกผิดหลายครั้ง → ล็อก', str_contains($c2->body, 'กรอกรหัสผิดหลายครั้งเกินไป'));
    $clearLocks();
    $c2->post('login-2fa.php', ['code' => $code2]);
    check('ผิดครบ 5 ครั้ง → รหัสนั้นใช้ไม่ได้อีก ต้องขอใหม่', $c2->status === 200 && str_contains($c2->body, 'รหัสไม่ถูกต้อง'));
    $c2->get('login-2fa.php?cancel=1');
    check('ยกเลิก → กลับหน้าเข้าสู่ระบบ', $c2->status === 302 && str_contains((string) $c2->location, 'login.php'));
    $c->get('account/security.php');
    check('หน้าตั้งค่าของแอดมิน: เปิดอยู่เสมอ ปิดไม่ได้', str_contains($c->body, 'เปิดอยู่เสมอ') && !str_contains($c->body, 'value="disable"'));

    echo "จดจำเครื่อง: กรอกรหัสครั้งแรกของเครื่อง\n";
    $devices = fn(int $id) => (int) $pdo->query("SELECT COUNT(*) FROM trusted_devices WHERE user_id = $id")->fetchColumn();
    $relogin = function (Client $cl, string $email) {
        $cl->get('account/security.php');
        if (str_contains($cl->body, 'logout.php')) $cl->post('logout.php', []);
        $cl->get('login.php');
        $cl->post('login.php', ['email' => $email, 'password' => 'password123']);
    };
    $pass2fa = function (Client $cl, string $email, bool $remember) use ($codeFor) {
        $cl->get('login-2fa.php');
        $cl->post('login-2fa.php', ['code' => $codeFor($email)] + ($remember ? ['remember' => '1'] : []));
    };
    $dev = $login($aEmail);
    $dev->get('login-2fa.php');
    check('หน้ากรอกรหัสมีตัวเลือก "จดจำเครื่องนี้" (เลือกไว้แล้ว)', (bool) preg_match('/name="remember" value="1" checked/', $dev->body));
    $pass2fa($dev, $aEmail, true);
    check('กรอกรหัส + จดจำ → บันทึกเครื่อง', $dev->status === 302 && $devices($aid) === 1);
    $relogin($dev, $aEmail);
    check('เครื่องเดิมเข้าสู่ระบบอีกครั้ง → ไม่ต้องกรอกรหัส', $dev->status === 302 && !str_contains((string) $dev->location, 'login-2fa') && $dev->get('admin/')->status === 200, (string) $dev->location);
    check('บันทึกการเข้าสู่ระบบ: เครื่องที่จดจำไว้', (bool) $audit("admin_id = $aid AND action = 'login' AND detail LIKE '%เครื่องที่จดจำไว้%'"));
    $codeFor($aEmail);
    $fresh = $login($aEmail);
    check('เครื่องใหม่ → ต้องกรอกรหัส', str_contains((string) $fresh->location, 'login-2fa.php'));
    $pass2fa($fresh, $aEmail, false);
    $relogin($fresh, $aEmail);
    check('ไม่เลือกจดจำ → ครั้งหน้ายังต้องกรอกรหัส', str_contains((string) $fresh->location, 'login-2fa.php') && $devices($aid) === 1);
    $codeFor($aEmail);
    $dev->get('account/security.php');
    check('หน้าความปลอดภัยแสดงเครื่องที่จดจำไว้ + "เครื่องนี้"', str_contains($dev->body, 'เครื่องที่จดจำไว้') && str_contains($dev->body, 'เครื่องนี้') && noPhpErrors($dev));
    $did = (int) $pdo->query("SELECT id FROM trusted_devices WHERE user_id = $aid")->fetchColumn();
    $dev->post('account/security.php', ['action' => 'forget', 'id' => $did]);
    check('นำเครื่องออกได้', $dev->status === 302 && $devices($aid) === 0);
    $relogin($dev, $aEmail);
    check('นำออกแล้ว → เครื่องนั้นต้องกรอกรหัสอีกครั้ง', str_contains((string) $dev->location, 'login-2fa.php'));
    $pass2fa($dev, $aEmail, true);
    Auth::setPassword($aid, 'password123');
    check('เปลี่ยนรหัสผ่าน → ล้างเครื่องที่จดจำไว้ทั้งหมด', $devices($aid) === 0);
    $relogin($dev, $aEmail);
    check('หลังเปลี่ยนรหัสผ่าน เครื่องเดิมต้องกรอกรหัสใหม่', str_contains((string) $dev->location, 'login-2fa.php'));
    $pass2fa($dev, $aEmail, true);
    $pdo->exec("UPDATE trusted_devices SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE user_id = $aid");
    $relogin($dev, $aEmail);
    check('หมดอายุ → ต้องกรอกรหัสใหม่', str_contains((string) $dev->location, 'login-2fa.php'));
    $codeFor($aEmail);
    $c = $login($aEmail);
    $pass2fa($c, $aEmail, false);
    check('เข้าสู่ระบบใหม่เพื่อทดสอบต่อ', $c->get('admin/')->status === 200);

    echo "บันทึกการกระทำของแอดมิน\n";
    $admin = $c;
    $admin->get('admin/messages.php');
    $admin->post('admin/messages.php', ['action' => 'done', 'id' => '999999999', 'note' => "หมายเหตุ $stamp", 'password' => 'secret-should-not-log']);
    $row = $audit("admin_id = $aid AND page = 'admin/messages.php'");
    check('บันทึกหน้า + คำสั่ง + รายการ + IP', $row && $row['action'] === 'done' && $row['target_id'] === '999999999' && $row['ip'] !== '');
    check('เก็บฟิลด์อื่น แต่ไม่เก็บรหัสผ่าน/โทเคน', $row && str_contains((string) $row['detail'], "หมายเหตุ $stamp") && !str_contains((string) $row['detail'], 'secret-should-not-log') && !str_contains((string) $row['detail'], '_csrf'));
    $admin->get('admin/payouts.php?export=pnd3&month=2026-01');
    check('ดาวน์โหลด ภ.ง.ด.3 ถูกบันทึก', (bool) $audit("admin_id = $aid AND action = 'export_pnd3' AND target_id = '2026-01'"));
    $admin->get('admin/audit.php');
    check('หน้าบันทึกแสดงรายการ (ชื่อคำสั่งภาษาไทย)', $admin->status === 200 && str_contains($admin->body, 'ดาวน์โหลด ภ.ง.ด.3') && noPhpErrors($admin));
    $admin->get('admin/user.php?id=' . $aid);
    check('หน้าผู้ใช้แสดงสถานะ 2FA', str_contains($admin->body, 'ยืนยันตัวตน 2 ขั้น') && str_contains($admin->body, 'บังคับ (แอดมิน)'));

    echo "ผู้ใช้ทั่วไป: เปิด / อุปกรณ์อื่น / ลืมรหัสผ่าน / ปิด\n";
    [$u, $uid, $uEmail] = $register('sec_user');
    $other = $login($uEmail);
    check('ลูกค้าไม่ถูกบังคับใช้ 2 ขั้น', $other->status === 302 && !str_contains((string) $other->location, 'login-2fa'));
    $u->get('account/security.php');
    check('หน้าตั้งค่า: ปุ่มส่งรหัสไปที่อีเมล', $u->status === 200 && str_contains($u->body, 'value="send"') && noPhpErrors($u));
    $u->post('account/security.php', ['action' => 'send']);
    $code = $codeFor($uEmail);
    check('กดส่งรหัส → ได้อีเมลรหัส 6 หลัก', strlen($code) === 6 && str_contains($u->body, 'ส่งรหัสไปที่'));
    $u->post('account/security.php', ['action' => 'enable', 'code' => $code === '000000' ? '111111' : '000000']);
    check('รหัสผิด → ไม่เปิด', str_contains($u->body, 'รหัสไม่ถูกต้อง') && !$is2fa($uid));
    $u->post('account/security.php', ['action' => 'enable', 'code' => $code]);
    check('รหัสถูก → เปิดแล้ว', $u->status === 302 && $is2fa($uid));
    check('อีเมลแจ้งเปิด 2FA', (bool) $pdo->query("SELECT 1 FROM email_outbox WHERE id > $mark AND template = 'two_factor_changed' AND to_email = " . $pdo->quote($uEmail))->fetchColumn());
    $other->get('account/');
    check('เปิดแล้ว → อุปกรณ์อื่นที่ค้างอยู่ถูกออกจากระบบ', $other->status === 302 && str_contains((string) $other->location, 'login.php'));
    check('อุปกรณ์ที่เปิดยังอยู่', $u->get('account/')->status === 200);
    check('ลูกค้าไม่มีบันทึกในบันทึกแอดมิน', !$audit("admin_id = $uid"));
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))')->execute([$uid, hash('sha256', $token)]);
    $r = new Client();
    $r->get("reset-password.php?token=$token");
    $r->post("reset-password.php?token=$token", ['token' => $token, 'password' => 'password123', 'password_confirm' => 'password123']);
    check('ตั้งรหัสผ่านใหม่ → ยังต้องกรอกรหัสจากอีเมล (ไม่ข้าม 2 ขั้น)', $r->status === 302 && str_contains((string) $r->location, 'login-2fa.php'), (string) $r->location);
    $codeFor($uEmail);
    $u = $login($uEmail);
    $u->get('login-2fa.php');
    $u->post('login-2fa.php', ['code' => $codeFor($uEmail)]);
    check('เข้าสู่ระบบด้วยรหัสจากอีเมล', $u->status === 302 && $u->get('account/security.php')->status === 200);
    $u->post('account/security.php', ['action' => 'send']);
    $code = $codeFor($uEmail);
    $u->post('account/security.php', ['action' => 'disable', 'password' => 'wrong-password', 'code' => $code]);
    check('ปิด 2 ขั้นต้องใช้รหัสผ่านถูก', str_contains($u->body, 'รหัสผ่านไม่ถูกต้อง') && $is2fa($uid));
    $u->post('account/security.php', ['action' => 'disable', 'password' => 'password123', 'code' => $code]);
    check('รหัสผ่าน + รหัสจากอีเมล → ปิดแล้ว (พิมพ์รหัสผ่านผิดไม่ทำให้รหัสเสีย)', $u->status === 302 && !$is2fa($uid));
    $pdo->exec("UPDATE users SET totp_enabled_at = NOW() WHERE id = $uid");
    exec('"' . PHP_BINARY . '" "' . APP_ROOT . '/tools/admin/reset-2fa.php" ' . escapeshellarg($uEmail), $out);
    check('tools/admin/reset-2fa.php ปิดให้ผู้ใช้ที่เข้าอีเมลไม่ได้', str_contains(implode("\n", $out), 'ปิดยืนยันตัวตน 2 ขั้น') && !$is2fa($uid) && (bool) $audit("action = '2fa_reset_cli' AND target_id = '$uid'"));
    echo "แจ้งเตือน error + health\n";
    $e = (new Client())->get('__test_throw.php?n=1');
    check('error → หน้า 500 พร้อมรหัสอ้างอิง (ไม่โชว์รายละเอียด)', $e->status === 500 && preg_match('/รหัสอ้างอิง: <code>([a-f0-9]{8})</', $e->body, $rm) === 1 && !str_contains($e->body, 'RuntimeException'));
    $log = (string) @file_get_contents("$logDir/errors-" . date('Y-m') . '.log');
    check('บันทึกลงไฟล์ log (มี trace)', str_contains($log, '"ref":"' . ($rm[1] ?? 'x') . '"') && str_contains($log, 'ทดสอบแจ้งเตือน error') && str_contains($log, '"trace"'));
    $mail = $pdo->query("SELECT * FROM email_outbox WHERE id > $mark AND template = 'error_alert'")->fetchAll();
    check('ส่งอีเมลแจ้งไปที่ ALERT_EMAIL', count($mail) === 1 && $mail[0]['to_email'] === $alertTo && str_contains($mail[0]['html'], $rm[1] ?? 'x'));
    check('อีเมลไม่มี stack trace', $mail && !str_contains($mail[0]['html'], '#0 '));
    (new Client())->get('__test_throw.php?n=2');
    check('error เดิมซ้ำ → ไม่ส่งอีเมลซ้ำ (แต่ยังบันทึก log)', (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE id > $mark AND template = 'error_alert'")->fetchColumn() === 1
        && substr_count((string) file_get_contents("$logDir/errors-" . date('Y-m') . '.log'), "\n") === 2);
    $h = (new Client())->get('health.php');
    check('health.php ปกติ → 200 OK ไม่มีคุกกี้ session', $h->status === 200 && trim($h->body) === 'OK' && !$h->header('Set-Cookie'), $h->status . ' ' . $h->body);
    $pdo->exec("INSERT INTO email_outbox (to_email, to_name, template, subject, html, text_body, send_after) VALUES ('stuck$stamp@example.com', 'x', 'welcome', 'x', 'x', 'x', NOW() - INTERVAL 2 HOUR)");
    $h = (new Client())->get('health.php');
    check('อีเมลค้างคิว (cron ไม่ทำงาน) → 503 FAIL: mail_queue', $h->status === 503 && str_contains($h->body, 'mail_queue'), $h->status . ' ' . $h->body);

    echo "ลืมตั้งค่ารับชำระเงินบนเว็บจริง: ห้ามจ่ายแบบจำลอง\n";
    [$pay, $payId] = $register('sec_pay');
    $product = $pdo->query("SELECT * FROM products WHERE status = 'approved' AND price_satang > 0 ORDER BY id LIMIT 1")->fetch();
    $order = Shop::createOrder($payId, [$product], ['name' => '', 'tax_id' => '', 'address' => '']);
    $pdo->exec("INSERT INTO consultation_bookings (offer_id, customer_id, scheduled_at, duration_minutes, price_satang, topic, question, status)
        SELECT id, $payId, NOW() + INTERVAL 30 DAY, duration_minutes, price_satang, 'ทดสอบ', 'ทดสอบ', 'payment_pending' FROM consultation_offers ORDER BY id LIMIT 1");
    $bookingId = (int) $pdo->lastInsertId();
    foreach (['คำสั่งซื้อ' => ['pay.php?order=' . $order['order_no'], "SELECT status FROM orders WHERE id = {$order['id']}", 'pending'],
              'ค่าปรึกษา' => ["consultation-pay.php?booking=$bookingId", "SELECT status FROM consultation_bookings WHERE id = $bookingId", 'payment_pending']] as $what => [$url, $sql, $unpaid]) {
        $pay->get($url);
        check("$what: ไม่มีปุ่มจำลอง บอกว่ายังไม่พร้อมรับชำระ", $pay->status === 200 && !str_contains($pay->body, 'mock_pay') && str_contains($pay->body, 'ระบบชำระเงินยังไม่พร้อมใช้งาน'));
        $pay->post($url, ['action' => 'mock_pay', 'method' => 'card']);
        check("$what: ส่งคำสั่งจำลองเองก็ไม่ถือว่าจ่ายแล้ว", $pdo->query($sql)->fetchColumn() === $unpaid);
    }

    echo "คุกกี้หลัง proxy / Content-Security-Policy\n";
    $raw = function (string $path, array $headers = []): array {
        $ch = curl_init(BASE . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $headers]);
        $r = (string) curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        return [substr($r, 0, $hs), substr($r, $hs)];
    };
    [$h] = $raw('login.php', ['X-Forwarded-Proto: https']);
    check('หลัง proxy/Cloudflare (X-Forwarded-Proto: https) → คุกกี้ session เป็น Secure', (bool) preg_match('/^Set-Cookie: acct_sid=[^\r\n]*;\s*secure/mi', $h));
    [$h] = $raw('login.php', ['CF-Visitor: {"scheme":"https"}']);
    check('Cloudflare (CF-Visitor) → คุกกี้ Secure', (bool) preg_match('/^Set-Cookie: acct_sid=[^\r\n]*;\s*secure/mi', $h));
    [$h] = $raw('login.php');
    check('http ธรรมดา → ไม่ตั้ง Secure (ไม่งั้นล็อกอินไม่ได้)', (bool) preg_match('/^Set-Cookie: acct_sid=/mi', $h) && !preg_match('/^Set-Cookie: acct_sid=[^\r\n]*secure/mi', $h));
    [$h, $b] = $raw('tax-calculator.php');
    preg_match('/^Content-Security-Policy: ([^\r\n]+)/mi', $h, $cm);
    $csp = $cm[1] ?? '';
    preg_match("/'nonce-([\\w-]+)'/", $csp, $nm);
    check('ส่ง CSP: สคริปต์เฉพาะเว็บเรา + nonce, ไม่มี unsafe-inline/eval ใน script-src', $csp !== '' && preg_match("/script-src [^;]*'self'/", $csp) && !preg_match("/script-src [^;]*unsafe-/", $csp) && str_contains($csp, "object-src 'none'"), $csp);
    check('<script> ในหน้ามี nonce ตรงกับ header', isset($nm[1]) && str_contains($b, '<script nonce="' . $nm[1] . '">window.TAX_RULES'));
    [, $b2] = $raw('tax-calculator.php');
    check('nonce เปลี่ยนทุก request', isset($nm[1]) && !str_contains($b2, $nm[1]));
    check('อนุญาตหน้าต่างชำระด้วยบัตรของ Opn (script + frame)', str_contains($csp, 'script-src') && preg_match('#script-src [^;]*https://cdn\.omise\.co#', $csp) && preg_match('#frame-src https://cdn\.omise\.co#', $csp));
    check('มี report-uri ไปที่ csp-report.php', str_contains($csp, 'report-uri /csp-report.php'));
    $ch = curl_init(BASE . 'csp-report.php');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/csp-report'],
        CURLOPT_POSTFIELDS => json_encode(['csp-report' => ['document-uri' => "http://x/t$stamp", 'violated-directive' => 'script-src-elem', 'blocked-uri' => 'inline']])]);
    curl_exec($ch);
    check('รับรายงาน CSP → 204 + บันทึกลง log', curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 204 && str_contains((string) @file_get_contents("$logDir/csp-" . date('Y-m') . '.log'), "t$stamp"));
    // ทุกหน้า/มุมมอง: ห้ามมี onclick= ฯลฯ หรือ <script> ที่ไม่มี nonce (CSP จะบล็อก → ปุ่มใช้ไม่ได้)
    $bad = [];
    foreach (array_merge(glob(APP_ROOT . '/public/{,account/,admin/}*.php', GLOB_BRACE), glob(APP_ROOT . '/src/views/*.php')) as $f) {
        $src = (string) file_get_contents($f);
        if (preg_match('/\son(click|change|submit|input|load|error|key\w+|mouse\w+|focus|blur)\s*=/i', $src) || preg_match('/<script(?![^>]*(\ssrc=|nonce_attr|nonce=))[^>]*>/i', $src)) $bad[] = basename($f);
    }
    check('ไม่มี inline event handler / <script> ไม่มี nonce ในหน้าเว็บ', !$bad, implode(', ', $bad));
} finally {
    proc_terminate($proc);
    proc_close($proc);
    $pdo->exec("DELETE FROM login_attempts WHERE login LIKE '2fa#%' OR login LIKE 'sec\\_%'");
    $pdo->exec("DELETE FROM admin_audit_log WHERE id > $auditMark");
    if (!empty($payId)) $pdo->exec("DELETE FROM consultation_bookings WHERE customer_id = $payId");
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
    array_map('unlink', glob("$logDir/*") ?: []);
    @rmdir($logDir);
}
finish();
