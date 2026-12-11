<?php
// ทดสอบ: ยืนยันตัวตน 2 ขั้น (TOTP), บันทึกการกระทำแอดมิน, แจ้งเตือน error และ health.php
// เปิดเว็บด้วย php -S (พอร์ต 8090) แบบระบบจริง: APP_DEBUG=0 (บังคับแอดมิน 2FA อัตโนมัติ) โดยไม่กระทบ Apache
// รัน: php tests/security-e2e.php
declare(strict_types=1);
define('BASE', 'http://127.0.0.1:8090/acct_market/');
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/lib-http.php';
require __DIR__ . '/../tools/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$mark = outbox_mark();
$auditMark = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM admin_audit_log')->fetchColumn();
$testUsers = [];
$logDir = sys_get_temp_dir() . "/alerts-$stamp";
@mkdir($logDir);
$alertTo = "alert$stamp@example.com";

$env = ['APP_DEBUG' => '0', 'APP_TEST_HOOKS' => '1', 'ALERT_EMAIL' => $alertTo, 'ALERT_LOG_DIR' => $logDir, 'SITE_URL' => 'http://127.0.0.1:8090',
        'SystemRoot' => getenv('SystemRoot'), 'TEMP' => sys_get_temp_dir(), 'TMP' => sys_get_temp_dir(), 'PATH' => getenv('PATH')];
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:8090', __DIR__ . '/app-router.php'], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pp, dirname(__DIR__), $env);
for ($i = 0; $i < 50; $i++) { if (@file_get_contents(BASE . 'health.php') !== false) break; usleep(100000); }

$register = function (string $who) use ($pdo, $stamp, &$testUsers): array {
    $c = new Client();
    $email = "$who$stamp@example.com";
    $c->get('register.php');
    $c->post('register.php', ['display_name' => "ทดสอบ $who", 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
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
$secretOf = fn(int $id) => (string) $pdo->query("SELECT totp_secret FROM users WHERE id = $id")->fetchColumn();
$now = fn() => intdiv(time(), TwoFactor::PERIOD);
// ให้ใช้รหัสช่วงเวลาปัจจุบันได้อีก (ทดสอบหลายขั้นภายใน 30 วินาทีโดยไม่ต้องรอ)
$freshStep = fn(int $id) => $pdo->exec("UPDATE users SET totp_last_step = NULL WHERE id = $id");
$audit = fn(string $where) => $pdo->query("SELECT * FROM admin_audit_log WHERE id > $auditMark AND $where ORDER BY id DESC LIMIT 1")->fetch();

try {
    echo "TOTP (RFC 6238)\n";
    $rfc = TwoFactor::b32encode('12345678901234567890');
    check('ค่าทดสอบ RFC: T=59 → 287082, T=1111111109 → 081804', TwoFactor::code($rfc, 1) === '287082' && TwoFactor::code($rfc, 37037036) === '081804');
    $s = TwoFactor::newSecret();
    check('กุญแจใหม่ 32 ตัว base32 + แปลงกลับได้ 20 ไบต์', strlen($s) === 32 && strlen(TwoFactor::b32decode($s)) === 20 && TwoFactor::b32encode(TwoFactor::b32decode($s)) === $s);
    $t = 1_700_000_000; $st = intdiv($t, 30);
    check('รับรหัสช่วงก่อน/หลัง 1 ช่วง (นาฬิกาคลาด)', TwoFactor::match($s, TwoFactor::code($s, $st - 1), null, $t) === $st - 1 && TwoFactor::match($s, TwoFactor::code($s, $st + 1), null, $t) === $st + 1);
    check('ไม่รับรหัสที่ห่างเกิน 1 ช่วง', TwoFactor::match($s, TwoFactor::code($s, $st - 2), null, $t) === null);
    check('ไม่รับรหัสที่ใช้ไปแล้ว (step <= ล่าสุด)', TwoFactor::match($s, TwoFactor::code($s, $st), $st, $t) === null);
    check('รับรหัสมีช่องว่าง "123 456"', TwoFactor::match($s, chunk_split(TwoFactor::code($s, $st), 3, ' '), null, $t) === $st);

    echo "บังคับแอดมินเปิด 2FA (ระบบจริง)\n";
    [$admin, $aid, $aEmail] = $register('sec_adm');
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $aid");
    $admin->get('admin/');
    check('แอดมินยังไม่เปิด 2FA → ถูกส่งไปหน้าตั้งค่า', $admin->status === 302 && str_contains((string) $admin->location, 'account/security.php'), $admin->status . ' ' . $admin->location);
    $admin->post('admin/messages.php', ['action' => 'done', 'id' => '0']);
    check('คำสั่ง POST ของแอดมินก็ถูกกันด้วย', $admin->status === 302 && str_contains((string) $admin->location, 'security.php'));
    $admin->get('account/security.php');
    check('หน้าตั้งค่าแสดงกุญแจ + ลิงก์ otpauth', preg_match('/id="totp-secret">([A-Z2-7 ]+)</', $admin->body, $m) === 1 && str_contains($admin->body, 'otpauth://totp/'));
    $secret = str_replace(' ', '', $m[1] ?? '');
    $admin->post('account/security.php', ['action' => 'enable', 'code' => '000000']);
    check('รหัสผิด → ไม่เปิด', $admin->status === 200 && str_contains($admin->body, 'รหัสไม่ถูกต้อง') && !$pdo->query("SELECT totp_enabled_at FROM users WHERE id = $aid")->fetchColumn());
    $pdo->exec("DELETE FROM login_attempts WHERE login LIKE '2fa#%'");
    $admin->post('account/security.php', ['action' => 'enable', 'code' => TwoFactor::code($secret, $now())]);
    check('รหัสถูก → เปิดแล้ว', $admin->status === 302 && $secretOf($aid) === $secret);
    check('อีเมลแจ้งเปิด 2FA', (bool) $pdo->query("SELECT 1 FROM email_outbox WHERE id > $mark AND template = 'two_factor_changed' AND to_email = " . $pdo->quote($aEmail))->fetchColumn());
    check('บันทึกการกระทำ: เปิด 2FA', (bool) $audit("admin_id = $aid AND action = '2fa_enabled'"));
    $admin->get('admin/');
    check('เปิดแล้ว → เข้าหน้าแอดมินได้ (session เดิมยังอยู่)', $admin->status === 200, (string) $admin->status);

    echo "บันทึกการกระทำของแอดมิน\n";
    $admin->get('admin/messages.php');
    $admin->post('admin/messages.php', ['action' => 'done', 'id' => '999999999', 'note' => "หมายเหตุ $stamp", 'password' => 'secret-should-not-log']);
    $row = $audit("admin_id = $aid AND page = 'admin/messages.php'");
    check('บันทึกหน้า + คำสั่ง + รายการ + IP', $row && $row['action'] === 'done' && $row['target_id'] === '999999999' && $row['ip'] !== '');
    check('เก็บฟิลด์อื่น แต่ไม่เก็บรหัสผ่าน/โทเคน', $row && str_contains((string) $row['detail'], "หมายเหตุ $stamp") && !str_contains((string) $row['detail'], 'secret-should-not-log') && !str_contains((string) $row['detail'], '_csrf'));
    $admin->get('admin/payouts.php?export=pnd3&month=2026-01');
    check('ดาวน์โหลด ภ.ง.ด.3 ถูกบันทึก', (bool) $audit("admin_id = $aid AND action = 'export_pnd3' AND target_id = '2026-01'"));
    $admin->get('admin/audit.php');
    check('หน้าบันทึกแสดงรายการ (ชื่อคำสั่งภาษาไทย)', $admin->status === 200 && str_contains($admin->body, 'เปิดยืนยันตัวตน 2 ขั้น') && str_contains($admin->body, 'ดาวน์โหลด ภ.ง.ด.3') && noPhpErrors($admin));
    $admin->get('admin/user.php?id=' . $aid);
    check('หน้าผู้ใช้แสดงสถานะ 2FA', str_contains($admin->body, 'ยืนยันตัวตน 2 ขั้น') && str_contains($admin->body, '>เปิด<'));

    echo "เข้าสู่ระบบ 2 ขั้น\n";
    $c = $login($aEmail);
    check('รหัสผ่านถูก → ไปหน้ากรอกรหัส 6 หลัก', $c->status === 302 && str_contains((string) $c->location, 'login-2fa.php'));
    $c->get('account/');
    check('ยังไม่ได้เข้าสู่ระบบจนกว่าจะกรอกรหัส', $c->status === 302 && str_contains((string) $c->location, 'login.php'));
    $c->get('login-2fa.php');
    $c->post('login-2fa.php', ['code' => '000000']);
    check('รหัสผิด → แจ้งเตือน', $c->status === 200 && str_contains($c->body, 'รหัสไม่ถูกต้อง'));
    $freshStep($aid);
    $code = TwoFactor::code($secret, $now());
    $c->post('login-2fa.php', ['code' => $code]);
    check('รหัสถูก → เข้าสู่ระบบ', $c->status === 302 && $c->get('admin/')->status === 200);
    check('บันทึกการเข้าสู่ระบบของแอดมิน (2 ขั้น)', (bool) $audit("admin_id = $aid AND action = 'login' AND detail LIKE '%6 หลัก%'"));
    $c2 = $login($aEmail);
    $c2->get('login-2fa.php');
    $c2->post('login-2fa.php', ['code' => $code]);
    check('ใช้รหัสเดิมซ้ำไม่ได้', $c2->status === 200 && str_contains($c2->body, 'รหัสไม่ถูกต้อง'));
    for ($i = 0; $i < 5; $i++) $c2->post('login-2fa.php', ['code' => '000000']);
    check('กรอกผิดหลายครั้ง → ล็อก', str_contains($c2->body, 'กรอกรหัสผิดหลายครั้งเกินไป'));
    $pdo->exec("DELETE FROM login_attempts WHERE login LIKE '2fa#%'");
    $c2->get('login-2fa.php?cancel=1');
    check('ยกเลิก → กลับหน้าเข้าสู่ระบบ', $c2->status === 302 && str_contains((string) $c2->location, 'login.php'));

    echo "อุปกรณ์อื่น / ลืมรหัสผ่าน / ปิด 2FA\n";
    [$u, $uid, $uEmail] = $register('sec_user');
    $other = $login($uEmail);
    check('ลูกค้าไม่ถูกบังคับเปิด 2FA', $other->status === 302 && !str_contains((string) $other->location, 'login-2fa'));
    $u->get('account/security.php');
    preg_match('/id="totp-secret">([A-Z2-7 ]+)</', $u->body, $m);
    $us = str_replace(' ', '', $m[1] ?? '');
    $u->post('account/security.php', ['action' => 'enable', 'code' => TwoFactor::code($us, $now())]);
    $other->get('account/');
    check('เปิด 2FA → อุปกรณ์อื่นที่ค้างอยู่ถูกออกจากระบบ', $other->status === 302 && str_contains((string) $other->location, 'login.php'));
    check('อุปกรณ์ที่เปิดยังอยู่', $u->get('account/')->status === 200);
    check('ลูกค้าไม่มีบันทึกในบันทึกแอดมิน', !$audit("admin_id = $uid"));
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))')->execute([$uid, hash('sha256', $token)]);
    $r = new Client();
    $r->get("reset-password.php?token=$token");
    $r->post("reset-password.php?token=$token", ['token' => $token, 'password' => 'password123', 'password_confirm' => 'password123']);
    check('ตั้งรหัสผ่านใหม่ → ยังต้องกรอกรหัส 6 หลัก (ไม่ข้าม 2FA)', $r->status === 302 && str_contains((string) $r->location, 'login-2fa.php'), (string) $r->location);
    $u = $login($uEmail);
    $freshStep($uid);
    $u->get('login-2fa.php');
    $u->post('login-2fa.php', ['code' => TwoFactor::code($us, $now())]);
    $u->get('account/security.php');
    $freshStep($uid);
    $u->post('account/security.php', ['action' => 'disable', 'password' => 'wrong-password', 'code' => TwoFactor::code($us, $now())]);
    check('ปิด 2FA ต้องใช้รหัสผ่านถูก', str_contains($u->body, 'รหัสผ่านไม่ถูกต้อง') && $secretOf($uid) !== '');
    $freshStep($uid);
    $u->post('account/security.php', ['action' => 'disable', 'password' => 'password123', 'code' => TwoFactor::code($us, $now())]);
    check('รหัสผ่าน + รหัส 6 หลัก → ปิดแล้ว', $u->status === 302 && $secretOf($uid) === '');
    exec('"' . PHP_BINARY . '" "' . APP_ROOT . '/tools/reset-2fa.php" ' . escapeshellarg($aEmail), $out);
    check('tools/reset-2fa.php ปิดให้แอดมินที่ทำโทรศัพท์หาย', str_contains(implode("\n", $out), 'ปิดยืนยันตัวตน 2 ขั้น') && $secretOf($aid) === '' && (bool) $audit("action = '2fa_reset_cli' AND target_id = '$aid'"));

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
    check('มี report-uri ไปที่ csp-report.php', str_contains($csp, 'report-uri /acct_market/csp-report.php'));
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
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
    array_map('unlink', glob("$logDir/*") ?: []);
    @rmdir($logDir);
}
finish();
