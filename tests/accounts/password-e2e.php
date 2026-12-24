<?php
// ทดสอบเปลี่ยนรหัสผ่าน: ตรวจรหัสเดิม, เงื่อนไขรหัสใหม่, ออกจากระบบอุปกรณ์อื่น, อีเมลแจ้งเตือน, จำกัดการเดา
// รัน: php tests/accounts/password-e2e.php  (ต้องเปิด Apache + MySQL)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$email = "pw$stamp@example.com";
$mark = outbox_mark();
$testUsers = [];
$hashOf = fn() => (string) $pdo->query('SELECT password_hash FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
$login = function (Client $c, string $pw) use ($email): void {
    $c->get('login.php');
    $c->post('login.php', ['email' => $email, 'password' => $pw]);
};
$change = function (Client $c, array $data): void {
    $c->get('account/password.php');
    $c->post('account/password.php', $data);
};

try {
    $guest = new Client();
    $guest->get('account/password.php');
    check('ยังไม่ล็อกอิน → พาไปหน้า login', $guest->status === 302 && str_contains((string) $guest->location, 'login.php'));

    $a = new Client();
    $a->get('register.php');
    test_register($a, ['display_name' => 'ทดสอบรหัสผ่าน', 'email' => $email, 'password' => 'oldpass123', 'password_confirm' => 'oldpass123', 'accept' => 1]);
    $uid = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $uid;
    $b = new Client();                      // อุปกรณ์ที่สอง
    $login($b, 'oldpass123');
    check('อุปกรณ์ที่สองเข้าสู่ระบบได้', $b->status === 302);

    $a->get('account/password.php');
    check('หน้าเปลี่ยนรหัสผ่านโหลดได้', $a->status === 200 && noPhpErrors($a) && str_contains($a->body, 'รหัสผ่านปัจจุบัน') && str_contains($a->body, 'account-nav'));
    $before = $hashOf();

    $change($a, ['current_password' => 'wrong-pass', 'new_password' => 'newpass456', 'new_password_confirm' => 'newpass456']);
    check('รหัสผ่านปัจจุบันผิด → ไม่เปลี่ยน', $a->status === 200 && str_contains($a->body, 'รหัสผ่านปัจจุบันไม่ถูกต้อง') && $hashOf() === $before);
    $change($a, ['current_password' => 'oldpass123', 'new_password' => 'short', 'new_password_confirm' => 'short']);
    check('รหัสใหม่สั้นเกิน → ไม่เปลี่ยน', str_contains($a->body, 'อย่างน้อย 8') && $hashOf() === $before);
    $change($a, ['current_password' => 'oldpass123', 'new_password' => 'newpass456', 'new_password_confirm' => 'newpass999']);
    check('ยืนยันไม่ตรงกัน → ไม่เปลี่ยน', str_contains($a->body, 'ไม่ตรงกัน') && $hashOf() === $before);
    $change($a, ['current_password' => 'oldpass123', 'new_password' => 'oldpass123', 'new_password_confirm' => 'oldpass123']);
    check('รหัสใหม่ซ้ำรหัสเดิม → ไม่เปลี่ยน', str_contains($a->body, 'ต้องไม่ซ้ำ') && $hashOf() === $before);
    check('ไม่สะท้อนรหัสผ่านกลับในหน้า', !str_contains($a->body, 'oldpass123') && !str_contains($a->body, 'newpass999'));
    $a->get('account/password.php');
    $a->post('account/password.php', ['current_password' => 'oldpass123', 'new_password' => 'newpass456', 'new_password_confirm' => 'newpass456'], false);
    check('ไม่มี CSRF token → 403', $a->status === 403 && $hashOf() === $before);

    // ลิงก์รีเซ็ตที่ค้างอยู่ต้องใช้ไม่ได้หลังเปลี่ยนรหัสผ่าน
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))')->execute([$uid, hash('sha256', $token)]);

    sleep(1);   // ให้เวลาเปลี่ยนรหัสผ่านอยู่หลังเวลาเข้าสู่ระบบของอุปกรณ์ที่สอง
    $change($a, ['current_password' => 'oldpass123', 'new_password' => 'newpass456', 'new_password_confirm' => 'newpass456']);
    check('เปลี่ยนรหัสผ่านสำเร็จ → กลับหน้าบัญชี', $a->status === 302 && str_contains((string) $a->location, 'account/') && $hashOf() !== $before);
    $a->get('account/');
    check('อุปกรณ์ที่เปลี่ยนยังอยู่ในระบบ + แจ้งสำเร็จ', $a->status === 200 && str_contains($a->body, 'เปลี่ยนรหัสผ่านเรียบร้อย'));
    $b->get('account/');
    check('อุปกรณ์อื่นถูกออกจากระบบ', $b->status === 302 && str_contains((string) $b->location, 'login.php'));
    check('ลิงก์รีเซ็ตที่ค้างอยู่ใช้ไม่ได้แล้ว', PasswordReset::check($token) === null);
    $mail = $pdo->query("SELECT * FROM email_outbox WHERE id > $mark AND to_email = " . $pdo->quote($email) . " AND template = 'password_changed'")->fetch();
    check('อีเมลแจ้งเตือนการเปลี่ยนรหัสผ่าน', $mail && str_contains($mail['html'], 'forgot-password.php'));

    $c = new Client();
    $login($c, 'oldpass123');
    check('รหัสผ่านเดิมเข้าไม่ได้', $c->status === 200);
    $login($c, 'newpass456');
    check('รหัสผ่านใหม่เข้าได้', $c->status === 302);

    // ลืมรหัสผ่าน → ตั้งใหม่ ก็ต้องออกจากระบบอุปกรณ์อื่นเช่นกัน
    $token2 = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))')->execute([$uid, hash('sha256', $token2)]);
    sleep(1);
    $d = new Client();
    $d->get('reset-password.php?token=' . $token2);
    $d->post('reset-password.php', ['token' => $token2, 'password' => 'resetpass789', 'password_confirm' => 'resetpass789']);
    check('รีเซ็ตรหัสผ่านสำเร็จ', $d->status === 302);
    $c->get('account/');
    check('รีเซ็ตแล้วอุปกรณ์อื่นถูกออกจากระบบ', $c->status === 302 && str_contains((string) $c->location, 'login.php'));
    $d->get('account/');
    check('อุปกรณ์ที่รีเซ็ตยังอยู่ในระบบ', $d->status === 200);

    // เดารหัสผ่านปัจจุบันผิดเกิน 5 ครั้ง → ล็อก แม้ครั้งต่อไปจะถูก
    for ($i = 0; $i < 5; $i++) $change($d, ['current_password' => "guess$i-xx", 'new_password' => 'another123', 'new_password_confirm' => 'another123']);
    $hashLocked = $hashOf();
    $change($d, ['current_password' => 'resetpass789', 'new_password' => 'another123', 'new_password_confirm' => 'another123']);
    check('เดาผิด 5 ครั้ง → ล็อก 15 นาที', str_contains($d->body, 'ผิดหลายครั้ง') && $hashOf() === $hashLocked);
} catch (Throwable $ex) {
    check('ไม่มี exception', false, $ex->getMessage() . ' @ ' . basename($ex->getFile()) . ':' . $ex->getLine());
} finally {
    dev_delete_users($testUsers);
    $pdo->exec('DELETE FROM password_resets WHERE user_id NOT IN (SELECT id FROM users)');
    outbox_cleanup($mark);
}
finish();
