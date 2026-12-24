<?php
// ทดสอบ: ใบเสร็จรับเงิน / ใบกำกับภาษี, เปลี่ยน-เพิ่มอีเมล, ตัวกรองบัญชีที่ลบแล้วในหน้าแอดมิน
// รัน: php tests/accounts/receipt-email-e2e.php  (ต้องเปิด Apache + MySQL)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$mark = outbox_mark();
$testUsers = [];
$orderIds = [];
$register = function (Client $c, array $form) use ($pdo, &$testUsers): int {
    $c->get('register.php');
    test_register($c, $form + ['password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $login = isset($form['email']) ? $form['email'] : Auth::loginToEmail($form['username']);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($login))->fetchColumn();
    $testUsers[] = $id;
    return $id;
};
$mailTo = fn(string $tpl, string $to) => $pdo->query("SELECT * FROM email_outbox WHERE id > $mark AND template = " . $pdo->quote($tpl) . ' AND to_email = ' . $pdo->quote($to) . ' ORDER BY id DESC LIMIT 1')->fetch();
$tokenIn = fn($mail) => $mail && preg_match('#verify-email\.php\?token=([a-f0-9]{64})#', $mail['html'], $m) ? $m[1] : null;

try {
    echo "ใบเสร็จรับเงิน\n";
    $buyer = new Client();
    $bEmail = "rcpt$stamp@example.com";
    $bid = $register($buyer, ['display_name' => 'ผู้ซื้อใบเสร็จ', 'email' => $bEmail]);
    $prod = $pdo->query("SELECT id, seller_id, title FROM products WHERE status = 'approved' AND price_satang > 0 LIMIT 1")->fetch();
    $mkOrder = function (string $status, ?string $invName = null) use ($pdo, $bid, $prod, $stamp, &$orderIds): string {
        $no = 'RC' . $stamp . count($orderIds);
        $pdo->prepare('INSERT INTO orders (order_no, buyer_id, total_satang, status, invoice_name, invoice_tax_id, invoice_address, paid_at) VALUES (?, ?, 107000, ?, ?, ?, ?, ' . ($status === 'pending' ? 'NULL' : 'NOW()') . ')')
            ->execute([$no, $bid, $status, $invName, $invName ? '0105555555555' : null, $invName ? '99 ถนนทดสอบ กรุงเทพฯ 10110' : null]);
        $oid = (int) $pdo->lastInsertId();
        $orderIds[] = $oid;
        $pdo->prepare('INSERT INTO order_items (order_id, product_id, seller_id, price_satang, commission_satang, seller_net_satang) VALUES (?, ?, ?, 107000, 0, 0)')
            ->execute([$oid, $prod['id'], $prod['seller_id']]);
        $pdo->prepare("INSERT INTO payments (order_id, provider, provider_ref, method, amount_satang, status) VALUES (?, 'omise', ?, 'promptpay', 107000, 'successful')")
            ->execute([$oid, "chrg_test_$no"]);
        return $no;
    };
    $paidNo = $mkOrder('paid', 'บริษัท ผู้ซื้อ จำกัด');
    $buyer->get('account/receipt.php?order=' . $paidNo);
    check('เปิดใบเสร็จของตัวเองได้', $buyer->status === 200 && str_contains($buyer->body, 'ใบเสร็จรับเงิน') && noPhpErrors($buyer), (string) $buyer->status);
    check('มีรายการ ยอดรวม และจำนวนเงินตัวอักษร', str_contains($buyer->body, e($prod['title'])) && str_contains($buyer->body, '1,070.00') && str_contains($buyer->body, 'หนึ่งพันเจ็ดสิบบาทถ้วน'));
    check('แสดงชื่อ/เลขภาษี/ที่อยู่ผู้ซื้อตามที่กรอกตอนชำระเงิน', str_contains($buyer->body, 'บริษัท ผู้ซื้อ จำกัด') && str_contains($buyer->body, '0-1055-55555-55-5') && str_contains($buyer->body, '99 ถนนทดสอบ'));
    check('แสดงวิธีชำระเงิน', str_contains($buyer->body, 'พร้อมเพย์'));
    check('ยังไม่จด VAT → ไม่มีบรรทัดภาษีมูลค่าเพิ่ม', !str_contains($buyer->body, 'ภาษีมูลค่าเพิ่ม 7%') && str_contains($buyer->body, 'ยังไม่ได้จดทะเบียนภาษีมูลค่าเพิ่ม'));
    [, $paidHtml] = Mail::render('order_paid_buyer', ['toName' => 'x', 'order' => Shop::orderByNo($paidNo), 'items' => []]);
    check('อีเมลชำระเงินสำเร็จมีลิงก์ใบเสร็จ', str_contains($paidHtml, 'account/receipt.php?order=' . $paidNo));

    $other = new Client();
    $register($other, ['display_name' => 'คนอื่น', 'email' => "other$stamp@example.com"]);
    $other->get('account/receipt.php?order=' . $paidNo);
    check('คนอื่นเปิดใบเสร็จไม่ได้ (404)', $other->status === 404);
    $pendNo = $mkOrder('pending');
    $buyer->get('account/receipt.php?order=' . $pendNo);
    check('คำสั่งซื้อยังไม่ชำระ → ไม่มีใบเสร็จ (404)', $buyer->status === 404);
    $refNo = $mkOrder('refunded');
    $buyer->get('account/receipt.php?order=' . $refNo);
    check('คืนเงินแล้ว → มีตราประทับยกเลิก', $buyer->status === 200 && str_contains($buyer->body, 'คืนเงินแล้ว'));

    // โหมดจด VAT: render ผ่าน CLI พร้อม env COMPANY_VAT=1 และ session ของผู้ซื้อ
    $tmp = tempnam(sys_get_temp_dir(), 'rc') . '.php';
    file_put_contents($tmp, '<?php $_SESSION = ["user_id" => ' . $bid . ', "auth_at" => time()]; $_GET["order"] = ' . var_export($paidNo, true) . '; require ' . var_export(APP_ROOT . '/public/account/receipt.php', true) . ';');
    $out = (string) shell_exec('set COMPANY_VAT=1&& "' . PHP_BINARY . '" "' . $tmp . '"');
    @unlink($tmp);
    check('จด VAT → หัวเป็นใบกำกับภาษี/ใบเสร็จรับเงิน', str_contains($out, 'ใบกำกับภาษี / ใบเสร็จรับเงิน'));
    check('ถอด VAT 7% จากราคารวม: 1,000.00 + 70.00', str_contains($out, 'ภาษีมูลค่าเพิ่ม 7%') && str_contains($out, '1,000.00') && str_contains($out, '70.00'));
    echo "เปลี่ยนอีเมล (รหัส OTP ไปที่อีเมลใหม่)\n";
    $buyer->get('account/email.php');
    check('หน้าอีเมลโหลดได้', $buyer->status === 200 && str_contains($buyer->body, 'อีเมลใหม่') && str_contains($buyer->body, 'set-tabs') && noPhpErrors($buyer));
    $newEmail = "new$stamp@example.com";
    $buyer->post('account/email.php', ['email' => $newEmail, 'password' => 'wrong-pass']);
    check('รหัสผ่านผิด → ไม่ส่งรหัส', str_contains($buyer->body, 'รหัสผ่านไม่ถูกต้อง') && test_mail_code($newEmail) === '');
    $buyer->post('account/email.php', ['email' => "other$stamp@example.com", 'password' => 'password123']);
    check('อีเมลที่มีคนใช้แล้ว → ไม่รับ', str_contains($buyer->body, 'อีเมลนี้มีผู้ใช้แล้ว'));
    $buyer->post('account/email.php', ['email' => $newEmail, 'password' => 'password123']);
    check('ส่งรหัสแล้วไปขั้นกรอกรหัส', $buyer->status === 302);
    $buyer->follow();
    $chCode = test_mail_code($newEmail);
    check('ส่งรหัส 6 หลักไปที่อีเมลใหม่', strlen($chCode) === 6 && str_contains($buyer->body, 'กรอกรหัสจากอีเมลใหม่') && str_contains($buyer->body, $newEmail));
    check('ยังไม่กรอกรหัส → อีเมลในบัญชียังเป็นอีเมลเดิม', $pdo->query("SELECT email FROM users WHERE id = $bid")->fetchColumn() === $bEmail);
    $buyer->post('account/email.php', ['action' => 'verify', 'code' => $chCode === '000000' ? '111111' : '000000']);
    check('รหัสผิด → ไม่เปลี่ยน', str_contains($buyer->body, 'รหัสไม่ถูกต้อง') && $pdo->query("SELECT email FROM users WHERE id = $bid")->fetchColumn() === $bEmail);
    $buyer->post('account/email.php', ['action' => 'verify', 'code' => $chCode]);
    $buyer->follow();
    check('รหัสถูก → เปลี่ยนอีเมลแล้ว + ถือว่ายืนยันแล้ว', str_contains($buyer->body, 'เปลี่ยนอีเมลเป็น')
        && $pdo->query("SELECT email FROM users WHERE id = $bid AND email_verified_at IS NOT NULL")->fetchColumn() === $newEmail);
    $notice = $mailTo('email_changed', $bEmail);
    check('แจ้งอีเมลเดิม (ปิดบังอีเมลใหม่บางส่วน)', $notice && !str_contains($notice['html'], $newEmail) && str_contains($notice['html'], '@example.com'));
    $l = new Client();
    $l->get('login.php');
    $l->post('login.php', ['email' => $newEmail, 'password' => 'password123']);
    check('เข้าสู่ระบบด้วยอีเมลใหม่ได้', $l->status === 302);

    echo "เพิ่มอีเมล (บัญชีชื่อผู้ใช้)\n";
    $un = new Client();
    $uname = "rcu$stamp";
    $unId = Auth::register(Auth::loginToEmail($uname), 'password123', $uname, 'buyer');   // บัญชีชื่อผู้ใช้แบบเก่า (สมัครใหม่ต้องใช้อีเมล)
    $testUsers[] = $unId;
    $un->get('login.php');
    $un->post('login.php', ['email' => $uname, 'password' => 'password123']);
    $un->get('account/email.php');
    check('บัญชีชื่อผู้ใช้เห็นหน้า "เพิ่มอีเมล"', str_contains($un->body, 'เพิ่มอีเมล') && str_contains($un->body, 'กู้รหัสผ่าน/รับแจ้งเตือนไม่ได้'));
    $addEmail = "added$stamp@example.com";
    $un->post('account/email.php', ['email' => $addEmail, 'password' => 'password123']);
    $un->follow();
    $un->post('account/email.php', ['action' => 'verify', 'code' => test_mail_code($addEmail)]);
    check('เพิ่มอีเมลสำเร็จ', $pdo->query("SELECT email FROM users WHERE id = $unId")->fetchColumn() === $addEmail);
    $l2 = new Client();
    $l2->get('login.php');
    $l2->post('login.php', ['email' => $addEmail, 'password' => 'password123']);
    check('เข้าสู่ระบบด้วยอีเมลที่เพิ่มได้', $l2->status === 302);

    echo "แอดมิน: บัญชีที่ลบแล้ว\n";
    $admin = new Client();
    $aid = $register($admin, ['display_name' => 'แอดมิน', 'email' => "radm$stamp@example.com"]);
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $aid");
    $gone = new Client();
    $gid = $register($gone, ['display_name' => "จะลบ $stamp", 'email' => "gone$stamp@example.com"]);
    AccountData::delete($gid);
    $admin->get('admin/users.php');
    check('รายชื่อปกติไม่แสดงบัญชีที่ลบแล้ว', $admin->status === 200 && !str_contains($admin->body, "admin/user.php?id=$gid\"") && str_contains($admin->body, 'ลบบัญชีแล้ว'));
    $admin->get('admin/users.php?side=deleted');
    check('ตัวกรอง "ลบบัญชีแล้ว" แสดงบัญชีนั้น', str_contains($admin->body, "admin/user.php?id=$gid\"") && noPhpErrors($admin));
    $admin->get("admin/user.php?id=$gid");
    check('หน้าผู้ใช้แจ้งว่าลบบัญชีแล้ว', str_contains($admin->body, 'ผู้ใช้ลบบัญชีนี้เอง'));
    $admin->get('admin/?tab=orders');
    check('แอดมินมีลิงก์ใบเสร็จในรายการคำสั่งซื้อ', str_contains($admin->body, 'receipt.php?order=' . $paidNo));
    $admin->get('account/receipt.php?order=' . $paidNo);
    check('แอดมินเปิดใบเสร็จของลูกค้าได้', $admin->status === 200);
} finally {
    foreach ($orderIds as $oid) {
        $pdo->exec("DELETE FROM payments WHERE order_id = $oid");
        $pdo->exec("DELETE FROM order_items WHERE order_id = $oid");
        $pdo->exec("DELETE FROM orders WHERE id = $oid");
    }
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
}
finish();
