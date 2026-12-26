<?php
// ทดสอบ: ยืนยันอีเมล (ส่งลิงก์, แบนเนอร์, กั้นหน้าผู้ให้บริการ, ลิงก์ใช้ครั้งเดียว, ส่งซ้ำจำกัด)
//        + ดาวน์โหลดข้อมูล + ลบบัญชี (ล้างข้อมูลส่วนตัว, เก็บเอกสารภาษี, ซ่อนสินค้า, กันลบเมื่อยังมีรายได้ค้าง)
// รัน: php tests/accounts/account-data-e2e.php  (ต้องเปิด Apache + MySQL)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$mark = outbox_mark();
$testUsers = [];
$register = function (Client $c, string $email, string $name) use ($pdo, &$testUsers): int {
    $c->get('register.php');
    test_register($c, ['display_name' => $name, 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    return $id;
};
$verifyLink = function (string $email) use ($pdo, $mark): ?string {
    $html = $pdo->query("SELECT html FROM email_outbox WHERE id > $mark AND template = 'verify_email' AND to_email = " . $pdo->quote($email) . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
    return $html && preg_match('#verify-email\.php\?token=([a-f0-9]{64})#', $html, $m) ? $m[1] : null;
};

try {
    echo "ยืนยันอีเมล\n";
    $u = new Client();
    $email = "verify$stamp@example.com";
    $uid = $register($u, $email, 'ทดสอบยืนยัน');
    check('สมัครผ่านรหัส OTP → อีเมลยืนยันแล้ว ไม่ต้องส่งลิงก์', $uid > 0 && $pdo->query("SELECT email_verified_at FROM users WHERE id = $uid")->fetchColumn() !== null && $verifyLink($email) === null);
    $pdo->exec("UPDATE users SET email_verified_at = NULL WHERE id = $uid");   // จำลองบัญชีเก่าที่ยังไม่ยืนยัน
    $u->get('account/');
    $u->post('verify-email.php', ['next' => '/account/']);
    $token = $verifyLink($email);
    check('กดส่งลิงก์ → ได้อีเมลยืนยัน', $token !== null);
    $u->get('account/');
    check('ยังไม่ยืนยัน → มีแถบแจ้งเตือน + ปุ่มส่งใหม่', str_contains($u->body, 'กรุณายืนยันอีเมล') && str_contains($u->body, 'ส่งลิงก์ใหม่'));
    $u->get('account/provider.php');
    check('ยังไม่ยืนยัน → สมัครเป็นผู้ให้บริการไม่ได้', $u->status === 302 && str_contains((string) $u->location, 'account/'));

    for ($i = 0; $i < 3; $i++) { $u->get('account/'); $u->post('verify-email.php', ['next' => '/account/']); }
    $u->follow();
    check('ส่งลิงก์ซ้ำเกิน 3 ครั้ง/ชม. → ถูกจำกัด', str_contains($u->body, 'ส่งลิงก์บ่อยเกินไป'));
    $sent = (int) $pdo->query("SELECT COUNT(*) FROM email_verifications WHERE user_id = $uid")->fetchColumn();
    check('มี token ไม่เกิน 3 ใน 1 ชม.', $sent === 3, (string) $sent);

    $u->get('verify-email.php?token=' . str_repeat('0', 64));
    $u->follow();
    check('token ผิด → แจ้งลิงก์ไม่ถูกต้อง', str_contains($u->body, 'ลิงก์ยืนยันไม่ถูกต้อง'));
    $latest = $verifyLink($email);
    $u->get('verify-email.php?token=' . $token);   // ลิงก์แรก (ยังไม่หมดอายุ) ก็ใช้ได้
    $u->follow();
    check('กดลิงก์ → ยืนยันสำเร็จ', str_contains($u->body, 'ยืนยันอีเมลเรียบร้อย') && $pdo->query("SELECT email_verified_at FROM users WHERE id = $uid")->fetchColumn() !== null);
    check('หลังยืนยัน แถบแจ้งเตือนหายไป', !str_contains($u->body, 'กรุณายืนยันอีเมล'));
    $u->get('verify-email.php?token=' . $latest);
    $u->follow();
    check('ลิงก์อื่นของบัญชีเดียวกันใช้ซ้ำไม่ได้', str_contains($u->body, 'ลิงก์ยืนยันไม่ถูกต้อง'));
    $u->get('account/provider.php');
    check('ยืนยันแล้ว → เปิดหน้าผู้ให้บริการได้', $u->status === 200 && noPhpErrors($u));

    echo "ดาวน์โหลดข้อมูล\n";
    $u->get('account/data.php');
    check('หน้าข้อมูลส่วนตัวโหลดได้', $u->status === 200 && str_contains($u->body, 'ลบบัญชีถาวร') && noPhpErrors($u));
    $pdo->exec("INSERT INTO cart_items (user_id, product_id) SELECT $uid, MIN(id) FROM products");
    $u->get('account/data.php?download=1');
    $data = json_decode($u->body, true);
    check('ดาวน์โหลด JSON ได้ + ไม่มีรหัสผ่าน', $u->status === 200 && str_contains((string) $u->header('Content-Disposition'), 'attachment')
        && ($data['account']['email'] ?? '') === $email && !str_contains($u->body, 'password_hash'));
    check('ไฟล์ข้อมูลมีสินค้าในตะกร้า', count($data['cart'] ?? []) === 1);

    echo "โปรไฟล์: รูป ชื่อ เบอร์โทร\n";
    $telN = '08' . substr((string) $stamp, -8);   // 0812345678 แบบไม่ซ้ำต่อรอบทดสอบ
    $tel = substr($telN, 0, 3) . ' ' . substr($telN, 3, 3) . ' ' . substr($telN, 6);
    $u->get('account/name.php');
    check('หน้าโปรไฟล์โหลดได้ + ปุ่มอัปโหลดรูป', $u->status === 200 && noPhpErrors($u) && str_contains($u->body, 'name="avatar"') && str_contains($u->body, 'ตัวอย่างที่คนอื่นจะเห็น'));
    $u->post('account/name.php', ['display_name' => 'ทดสอบยืนยัน', 'phone' => 'abc']);
    check('เบอร์โทรผิดรูปแบบ → ไม่รับ', $u->status === 200 && str_contains($u->body, 'เบอร์โทรไม่ถูกต้อง'));
    $png = tempnam(sys_get_temp_dir(), 'av') . '.png';
    $im = imagecreatetruecolor(400, 300);
    imagefill($im, 0, 0, imagecolorallocate($im, 184, 142, 47));
    imagepng($im, $png);
    imagedestroy($im);
    $u->get('account/name.php');
    $u->postMultipart('account/name.php', ['display_name' => '  ชื่อ   ใหม่ ', 'phone' => $tel], ['avatar' => [$png, 'me.png']]);
    @unlink($png);
    $prof = $pdo->query("SELECT display_name, phone, avatar_url FROM users WHERE id = $uid")->fetch();
    $avFile = APP_ROOT . '/public/' . (string) $prof['avatar_url'];
    $avInfo = $prof['avatar_url'] ? @getimagesize($avFile) : false;
    check('บันทึกชื่อ (ตัดช่องว่าง) + เบอร์โทร', $u->status === 302 && $prof['display_name'] === 'ชื่อ ใหม่' && $prof['phone'] === $tel);
    check('อัปโหลดรูป → ครอปเป็น 256×256 WEBP', $avInfo && $avInfo[0] === 256 && $avInfo[1] === 256 && $avInfo[2] === IMAGETYPE_WEBP && str_starts_with((string) $prof['avatar_url'], 'uploads/avatars/'));
    $u->get('account/');
    check('รูปแสดงในหน้าบัญชีและเมนูข้าง', substr_count($u->body, (string) $prof['avatar_url']) >= 2);
    $fake = tempnam(sys_get_temp_dir(), 'av');
    file_put_contents($fake, '<?php echo 1;');
    $u->get('account/name.php');
    $u->postMultipart('account/name.php', ['display_name' => 'ชื่อ ใหม่'], ['avatar' => [$fake, 'x.png']]);
    @unlink($fake);
    check('ไฟล์ที่ไม่ใช่รูป → ไม่รับ', $u->status === 200 && str_contains($u->body, 'รองรับเฉพาะรูป'));
    $u->get('account/name.php');
    $u->post('account/name.php', ['action' => 'remove_avatar']);
    check('ลบรูป → ลบไฟล์ด้วย', $pdo->query("SELECT avatar_url FROM users WHERE id = $uid")->fetchColumn() === null && !is_file($avFile));

    echo "เข้าสู่ระบบด้วยเบอร์โทร\n";
    check('เก็บเบอร์มาตรฐานไว้เข้าสู่ระบบ', $pdo->query("SELECT phone_login FROM users WHERE id = $uid")->fetchColumn() === $telN);
    foreach (['+66 ' . substr($telN, 1), str_replace(' ', '-', $tel), $telN] as $form) {
        $pc = new Client();
        $pc->get('login.php');
        $pc->post('login.php', ['email' => $form, 'password' => 'password123']);
        check("เข้าสู่ระบบด้วยเบอร์รูปแบบ $form ได้", $pc->status === 302 && !str_contains((string) $pc->location, 'login'), (string) $pc->location);
    }
    $pc = new Client();
    $pc->get('login.php');
    $pc->post('login.php', ['email' => $telN, 'password' => 'wrong-pass1']);
    check('เบอร์ถูกแต่รหัสผิด → เข้าไม่ได้', $pc->status === 200 && str_contains($pc->body, 'ไม่ถูกต้อง'));
    $other = new Client();
    $oid = $register($other, "tel$stamp@example.com", 'เบอร์ซ้ำ');
    $other->get('account/name.php');
    $other->post('account/name.php', ['display_name' => 'เบอร์ซ้ำ', 'phone' => '+66' . substr($telN, 1)]);
    check('เบอร์ที่บัญชีอื่นใช้แล้ว → ไม่รับ', $other->status === 200 && str_contains($other->body, 'บัญชีอื่นแล้ว'));
    $fp = new Client();
    $fp->get('forgot-password.php');
    $resetMark = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM email_outbox')->fetchColumn();
    $fp->post('forgot-password.php', ['email' => $tel]);
    check('ลืมรหัสผ่านด้วยเบอร์ → ส่งลิงก์ไปที่อีเมลของบัญชี', str_contains($fp->body, 'อีเมลของบัญชี')
        && (bool) $pdo->query("SELECT 1 FROM email_outbox WHERE id > $resetMark AND template = 'password_reset' AND to_email = " . $pdo->quote($email))->fetchColumn());

    echo "ลบบัญชี: กันกรณียังมีรายได้ค้าง\n";
    $seller = new Client();
    $sEmail = "delseller$stamp@example.com";
    $sid = $register($seller, $sEmail, 'ผู้ขายจะลบ');
    test_make_provider($sid);
    $pdo->exec("UPDATE users SET role = 'accountant' WHERE id = $sid");
    $cat = (int) $pdo->query('SELECT id FROM categories LIMIT 1')->fetchColumn();
    $pdo->prepare("INSERT INTO products (seller_id, category_id, title, slug, description, price_satang, status) VALUES (?, ?, ?, ?, 'x', 10000, 'approved')")
        ->execute([$sid, $cat, "สินค้าผู้ขายจะลบ $stamp", "del-$stamp"]);
    $pid = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO orders (order_no, buyer_id, total_satang, status, invoice_name, invoice_tax_id, paid_at) VALUES (?, ?, 10000, 'paid', 'ผู้ซื้อ', '0000000000000', NOW())")
        ->execute(["DEL$stamp", $uid]);
    $oid = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO order_items (order_id, product_id, seller_id, price_satang, commission_satang, seller_net_satang) VALUES (?, ?, ?, 10000, 2000, 8000)')
        ->execute([$oid, $pid, $sid]);
    $seller->get('account/data.php');
    check('ผู้ขายมีรายได้ยังไม่โอน → ลบไม่ได้', str_contains($seller->body, 'ยังลบบัญชีไม่ได้') && !str_contains($seller->body, 'name="confirm"'));
    $seller->post('account/data.php', ['action' => 'delete', 'password' => 'password123', 'confirm' => 'ลบบัญชี']);
    check('ส่งฟอร์มลบตรงๆ ก็ถูกปฏิเสธ', $pdo->query("SELECT deleted_at FROM users WHERE id = $sid")->fetchColumn() === null);

    // สมมติโอนครบแล้ว: ผูกรายการขายกับ payout ที่จ่ายแล้ว
    $pdo->prepare("INSERT INTO payouts (seller_id, period_start, period_end, item_count, gross_satang, wht_rate, wht_satang, net_satang, status, legal_name, tax_id, bank_code, bank_account, paid_at)
                   VALUES (?, CURDATE(), CURDATE(), 1, 8000, 0, 0, 8000, 'paid', 'ผู้ขาย ทดสอบ', '1234567890121', 'SCB', '1234567890', NOW())")->execute([$sid]);
    $payId = (int) $pdo->lastInsertId();
    $oiId = (int) $pdo->query("SELECT id FROM order_items WHERE order_id = $oid")->fetchColumn();
    $pdo->prepare('INSERT INTO payout_items (payout_id, order_item_id) VALUES (?, ?)')->execute([$payId, $oiId]);

    echo "ลบบัญชี\n";
    $seller->get('account/data.php');
    check('โอนครบแล้ว → แสดงฟอร์มลบ', str_contains($seller->body, 'name="confirm"'));
    $seller->post('account/data.php', ['action' => 'delete', 'password' => 'wrong-pass', 'confirm' => 'ลบ']);
    check('รหัสผ่านผิด/คำยืนยันผิด → ไม่ลบ', str_contains($seller->body, 'รหัสผ่านไม่ถูกต้อง') && str_contains($seller->body, 'ให้ตรง')
        && $pdo->query("SELECT deleted_at FROM users WHERE id = $sid")->fetchColumn() === null);
    $pdo->prepare('DELETE FROM login_attempts WHERE login = ?')->execute([$sEmail]);
    $seller->get('account/data.php');
    $pdo->exec("INSERT INTO cart_items (user_id, product_id) SELECT $sid, MIN(id) FROM products");
    $seller->post('account/data.php', ['action' => 'delete', 'password' => 'password123', 'confirm' => 'ลบบัญชี']);
    check('ลบสำเร็จ → ออกจากระบบ กลับหน้าแรก', $seller->status === 302);
    $row = $pdo->query("SELECT * FROM users WHERE id = $sid")->fetch();
    check('ล้างอีเมล/ชื่อ + ตั้ง deleted_at', $row['deleted_at'] !== null && $row['email'] !== $sEmail && $row['display_name'] === AccountData::DELETED_NAME && $row['role'] === 'buyer');
    check('ลบตะกร้าของบัญชี', !$pdo->query("SELECT 1 FROM cart_items WHERE user_id = $sid")->fetchColumn());
    check('ลบข้อมูลยืนยันตัวตน', !$pdo->query("SELECT 1 FROM provider_profiles WHERE user_id = $sid")->fetchColumn());
    check('สินค้าถูกซ่อน', $pdo->query("SELECT status FROM products WHERE id = $pid")->fetchColumn() === 'hidden');
    check('เก็บคำสั่งซื้อ + รายการโอน (สำเนาชื่อ/เลขภาษี) ไว้', (bool) $pdo->query("SELECT 1 FROM order_items WHERE id = $oiId")->fetchColumn()
        && $pdo->query("SELECT tax_id FROM payouts WHERE id = $payId")->fetchColumn() === '1234567890121');
    check('ส่งอีเมลยืนยันการลบไปที่อีเมลเดิม', (bool) $pdo->query("SELECT 1 FROM email_outbox WHERE id > $mark AND template = 'account_deleted' AND to_email = " . $pdo->quote($sEmail))->fetchColumn());
    $seller->get('account/');
    check('session เดิมใช้ไม่ได้แล้ว', $seller->status === 302 && str_contains((string) $seller->location, 'login.php'));
    $l = new Client();
    $l->get('login.php');
    $l->post('login.php', ['email' => $sEmail, 'password' => 'password123']);
    check('เข้าสู่ระบบด้วยบัญชีที่ลบแล้วไม่ได้', $l->status === 200 && str_contains($l->body, 'ไม่ถูกต้อง'));
    $again = new Client();
    $newId = $register($again, $sEmail, 'สมัครใหม่');
    check('อีเมลเดิมนำไปสมัครใหม่ได้', $newId > 0 && $newId !== $sid);

    echo "ลบบัญชีนักบัญชีที่มีนัดปรึกษา\n";
    $acc = new Client();
    $accId = $register($acc, "delacc$stamp@example.com", 'นักบัญชีจะลบ');
    $pdo->prepare("INSERT INTO accountant_profiles (user_id, office_name, slug, province, phone, license_cpa) VALUES (?, ?, ?, 'กรุงเทพมหานคร', '021234567', '12345')")
        ->execute([$accId, "สำนักงานจะลบ $stamp", "delacc-$stamp"]);
    $profId = (int) $pdo->lastInsertId();
    $offer = Consultations::saveOffer($profId, ['price_baht' => '390', 'is_active' => 1, 'intro' => 'แนะนำตัว']);
    $day = (new DateTimeImmutable('next monday'))->format('Y-m-d');
    $book = fn(string $time): int => Consultations::createBooking($offer, $uid, ['scheduled_at' => $day . "T$time", 'topic' => 'ภาษี', 'question' => 'ทดสอบ']);
    [$paidId, $reqId] = [$book('10:00'), $book('11:00')];
    $status = fn(int $id) => $pdo->query("SELECT status FROM consultation_bookings WHERE id = $id")->fetchColumn();
    $pdo->exec("UPDATE consultation_bookings SET status = 'payment_pending' WHERE id = $paidId");
    $acc->get('account/data.php');
    check('มีนัดรอชำระเงิน → ลบไม่ได้', str_contains($acc->body, 'ยังมีนัดปรึกษา') && !str_contains($acc->body, 'name="confirm"'));
    ConsultationPayments::mockPay($paidId, $uid, 'card');
    $acc->get('account/data.php');
    check('มีนัดที่ชำระแล้วแต่ยังไม่เสร็จ → ลบไม่ได้', str_contains($acc->body, 'ยังมีนัดปรึกษา') && !str_contains($acc->body, 'name="confirm"'));
    $threw = false;
    try { AccountData::delete($accId); } catch (RuntimeException) { $threw = true; }
    check('เรียกลบตรงๆ ก็ถูกปฏิเสธ ข้อมูลไม่เปลี่ยน', $threw && $pdo->query("SELECT deleted_at FROM users WHERE id = $accId")->fetchColumn() === null && $status($reqId) === 'requested');
    $pub = new Client();
    $pub->get("accountant.php?slug=delacc-$stamp");
    check('ก่อนลบ หน้าโปรไฟล์เปิดได้', $pub->status === 200);
    $pdo->exec("UPDATE consultation_bookings SET status = 'completed' WHERE id = $paidId");
    $acc->get('account/data.php');
    $acc->post('account/data.php', ['action' => 'delete', 'password' => 'password123', 'confirm' => 'ลบบัญชี']);
    check('นัดเสร็จสิ้นแล้ว → ลบบัญชีได้', $pdo->query("SELECT deleted_at FROM users WHERE id = $accId")->fetchColumn() !== null);
    check('นัดที่จ่ายแล้วและประวัติชำระเงินยังอยู่', $status($paidId) === 'completed'
        && $pdo->query("SELECT status FROM consultation_payment_attempts WHERE booking_id = $paidId")->fetchColumn() === 'successful');
    check('คำขอที่ยังไม่ตอบ → ยกเลิก', $status($reqId) === 'cancelled');
    $prof = $pdo->query("SELECT * FROM accountant_profiles WHERE id = $profId")->fetch();
    check('โปรไฟล์ล้างข้อมูลส่วนตัว + ปิดรับจอง', $prof['office_name'] === AccountData::DELETED_NAME && $prof['phone'] === null && $prof['license_cpa'] === null
        && $pdo->query("SELECT CONCAT(is_active, COALESCE(intro, '')) FROM consultation_offers WHERE accountant_id = $profId")->fetchColumn() === '0');
    $u->get('account/consultations.php');
    check('ลูกค้ายังเห็นนัดเดิม', $u->status === 200 && noPhpErrors($u) && str_contains($u->body, AccountData::DELETED_NAME));
    $pub->get('accountant.php?slug=' . $prof['slug']);
    $gone = $pub->status === 404;
    $pub->get('sitemap.php');
    check('ไม่แสดงในหน้าโปรไฟล์ ทำเนียบ และ sitemap', $gone && $pub->status === 200 && !str_contains($pub->body, $prof['slug'])
        && Accountants::search(['q' => AccountData::DELETED_NAME])['total'] === 0);

    $u->get('account/data.php');
    check('แอดมิน/ผู้ซื้อทั่วไป: ผู้ซื้อลบได้ (ไม่มีรายได้ค้าง)', str_contains($u->body, 'ลบบัญชีถาวร'));
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $uid");
    $u->get('account/data.php');
    check('บัญชีแอดมินลบเองไม่ได้', str_contains($u->body, 'บัญชีแอดมินลบเองไม่ได้'));

    // เก็บกวาดข้อมูลทดสอบที่ลบผ่าน dev_delete_users ไม่ได้ (FK RESTRICT)
    $pdo->exec("DELETE FROM payout_items WHERE payout_id = $payId");
    $pdo->exec("DELETE FROM payouts WHERE id = $payId");
    $pdo->exec("DELETE FROM order_items WHERE order_id = $oid");
    $pdo->exec("DELETE FROM orders WHERE id = $oid");
    $pdo->exec("DELETE FROM products WHERE id = $pid");
} finally {
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
}
finish();
