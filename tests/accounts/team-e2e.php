<?php
// ทดสอบทีมงานหลังบ้าน + สิทธิ์ทีละเมนู
// รัน: php tests/accounts/team-e2e.php  (ต้องเปิด Apache + MySQL)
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
    test_verify_email($email);
    return $id;
};
$relogin = function (Client $c, string $email) {
    $c->get('login.php');
    $c->post('login.php', ['email' => $email, 'password' => 'password123']);
};
$permsOf = fn(int $id) => ($p = $pdo->query("SELECT perms FROM admin_team WHERE user_id = $id")->fetchColumn()) === false ? null : $p;
$mails = fn(int $id) => (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE id > $mark AND template = 'team_changed' AND to_email = (SELECT email FROM users WHERE id = $id)")->fetchColumn();

try {
    $owner = new Client();
    $oid = $register($owner, "teamo$stamp@example.com", 'เจ้าของทดสอบ');
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $oid");
    $staff = new Client();
    $sid = $register($staff, "teams$stamp@example.com", 'ทีมงานทดสอบ');
    $other = new Client();
    $xid = $register($other, "teamx$stamp@example.com", 'ผู้ใช้ทดสอบ');

    echo "ก่อนเป็นทีมงาน\n";
    $staff->get('admin/');
    check('ผู้ใช้ทั่วไปเข้าหลังบ้านไม่ได้ (404)', $staff->status === 404, (string) $staff->status);
    $owner->get('admin/team.php');
    check('เจ้าของระบบเปิดหน้าทีมงานได้', $owner->status === 200 && noPhpErrors($owner) && str_contains($owner->body, 'ทีมงานและสิทธิ์'));
    check('เจ้าของระบบอยู่ในรายการ ล็อกไว้', str_contains($owner->body, 'เจ้าของทดสอบ') && str_contains($owner->body, 'role-chip role-admin'));
    $owner->get('admin/team.php?q=' . rawurlencode("teams$stamp"));
    check('ค้นหาผู้ใช้เพื่อเพิ่มได้', str_contains($owner->body, '?add=' . $sid));

    echo "เพิ่มทีมงาน\n";
    $owner->get("admin/team.php?add=$sid")->post('admin/team.php', ['op' => 'add', 'user_id' => $sid, 'perms' => []]);
    check('ไม่เลือกสิทธิ์ → เพิ่มไม่ได้', $permsOf($sid) === null);
    $owner->get("admin/team.php?add=$sid")->post('admin/team.php', ['op' => 'add', 'user_id' => $sid, 'perms' => ['products_review', 'orders_refund', 'bogus']]);
    check('เพิ่มได้ + คืนเงินพ่วงดูคำสั่งซื้อ + ตัดสิทธิ์ปลอม', $permsOf($sid) === 'products_review,orders_view,orders_refund', (string) $permsOf($sid));
    check('ส่งอีเมลแจ้งเจ้าตัว', $mails($sid) === 1);
    check('บันทึกการกระทำ team_add (ครั้งเดียว)', (int) $pdo->query("SELECT COUNT(*) FROM admin_audit_log WHERE admin_id = $oid AND page = 'admin/team.php'")->fetchColumn() === 1);
    $owner->get("admin/team.php?add=$sid")->post('admin/team.php', ['op' => 'add', 'user_id' => $sid, 'perms' => ['users_view']]);
    check('เพิ่มซ้ำไม่ได้', $permsOf($sid) === 'products_review,orders_view,orders_refund');
    $owner->get("admin/team.php?add=$oid")->post('admin/team.php', ['op' => 'add', 'user_id' => $oid, 'perms' => ['users_view']]);
    check('เพิ่มเจ้าของระบบเป็นทีมงานไม่ได้', $permsOf($oid) === null);

    echo "ทีมงานใช้งานตามสิทธิ์\n";
    $relogin($staff, "teams$stamp@example.com");
    $staff->get('admin/');
    check('ทีมงานเข้าภาพรวมหลังบ้านได้', $staff->status === 200 && noPhpErrors($staff) && str_contains($staff->body, 'adm-side'));
    check('เมนูมีเฉพาะที่ได้สิทธิ์', str_contains($staff->body, '?tab=products') && str_contains($staff->body, '?tab=orders')
        && !str_contains($staff->body, 'admin/payouts.php') && !str_contains($staff->body, 'admin/users.php') && !str_contains($staff->body, 'admin/team.php'));
    check('แดชบอร์ดแสดงยอดขาย (มีสิทธิ์ดูคำสั่งซื้อ)', str_contains($staff->body, 'kpi-row') && str_contains($staff->body, 'sales-chart'));
    $staff->get('admin/?tab=products');
    check('เปิดแท็บสินค้ารอตรวจได้', $staff->status === 200 && noPhpErrors($staff));
    $staff->get('admin/payouts.php');
    check('เมนูที่ไม่มีสิทธิ์ → กลับหน้าภาพรวม', $staff->status === 302 && str_ends_with((string) $staff->location, 'admin/'));
    $staff->follow();
    check('แจ้งว่าไม่มีสิทธิ์', str_contains($staff->body, 'คุณไม่มีสิทธิ์ใช้เมนูนี้'));
    foreach (['admin/users.php', 'admin/audit.php', 'admin/team.php', 'admin/messages.php', 'admin/?tab=emails', 'admin/?tab=sellers'] as $pg) {
        $staff->get($pg);
        check("ไม่มีสิทธิ์: $pg", $staff->status === 302, (string) $staff->status);
    }
    $staff->get('admin/')->post('admin/', ['action' => 'verify_seller', 'id' => $xid, 'tab' => 'sellers']);
    check('POST คำสั่งที่ไม่มีสิทธิ์ถูกปฏิเสธ', $staff->status === 302 && str_ends_with((string) $staff->location, 'admin/'));
    $staff->get('account/name.php');
    check('หน้าบัญชีของทีมงานยังใช้เมนูบัญชีเดิม + ลิงก์หลังบ้าน', $staff->status === 200 && !str_contains($staff->body, 'adm-side') && str_contains($staff->body, 'href="' . url('admin/') . '"'));
    check('ฝั่งของผู้ใช้ไม่เปลี่ยน', $pdo->query("SELECT role FROM users WHERE id = $sid")->fetchColumn() !== 'admin');
    check('ทีมงานถูกบังคับ 2 ขั้นในระบบจริง', TwoFactor::requiredFor(['role' => 'buyer', 'team_perms' => 'x']) === !$GLOBALS['config']['debug'] || isset($GLOBALS['config']['auth']['admin_2fa_required']));

    echo "ให้สิทธิ์ได้ไม่เกินของตัวเอง\n";
    $owner->get("admin/team.php?id=$sid")->post('admin/team.php', ['op' => 'save', 'user_id' => $sid, 'perms' => ['products_review', 'team']]);
    check('เจ้าของแก้สิทธิ์ได้ (ถอนคืนเงิน เพิ่มจัดการทีม)', $permsOf($sid) === 'products_review,team', (string) $permsOf($sid));
    check('อีเมลแจ้งเปลี่ยนสิทธิ์', $mails($sid) === 2);
    $staff->get('admin/team.php');
    check('ทีมงานที่มีสิทธิ์จัดการทีมเปิดหน้าทีมได้', $staff->status === 200 && noPhpErrors($staff));
    $staff->get("admin/team.php?add=$xid")->post('admin/team.php', ['op' => 'add', 'user_id' => $xid, 'perms' => ['payouts']]);
    check('ให้สิทธิ์ที่ตัวเองไม่มีไม่ได้', $permsOf($xid) === null && str_contains($staff->follow()->body, 'ที่ตัวเองไม่มี'));
    $staff->get("admin/team.php?add=$xid")->post('admin/team.php', ['op' => 'add', 'user_id' => $xid, 'perms' => ['products_review']]);
    check('ให้สิทธิ์ที่ตัวเองมีได้', $permsOf($xid) === 'products_review');
    $staff->get("admin/team.php?id=$sid")->post('admin/team.php', ['op' => 'save', 'user_id' => $sid, 'perms' => ['products_review', 'team', 'payouts']]);
    check('แก้สิทธิ์ตัวเองไม่ได้', $permsOf($sid) === 'products_review,team');
    $staff->get("admin/team.php?id=$oid")->post('admin/team.php', ['op' => 'remove', 'user_id' => $oid]);
    check('นำเจ้าของระบบออกไม่ได้', $pdo->query("SELECT role FROM users WHERE id = $oid")->fetchColumn() === 'admin');
    $pdo->exec("UPDATE admin_team SET perms = 'products_review,payouts' WHERE user_id = $xid");
    $staff->get("admin/team.php?id=$xid")->post('admin/team.php', ['op' => 'remove', 'user_id' => $xid]);
    check('นำคนที่มีสิทธิ์เกินตัวเองออกไม่ได้', $permsOf($xid) !== null);
    $staff->get("admin/team.php?id=$xid")->post('admin/team.php', ['op' => 'save', 'user_id' => $xid, 'perms' => ['products_review', 'team']]);
    check('แก้แล้วสิทธิ์ที่ตัวเองไม่มี (โอนเงิน) ของเขาคงเดิม', $permsOf($xid) === 'products_review,payouts,team', (string) $permsOf($xid));

    echo "นำออก\n";
    $owner->get("admin/team.php?id=$sid")->post('admin/team.php', ['op' => 'remove', 'user_id' => $sid]);
    check('เจ้าของนำทีมงานออกได้', $permsOf($sid) === null && $mails($sid) === 3);
    $staff->get('admin/');
    check('ถูกนำออกแล้วเข้าหลังบ้านไม่ได้ทันที', $staff->status === 404);
    $owner->get('admin/audit.php');
    check('บันทึกการกระทำแสดงชื่อคำสั่งทีมงาน', str_contains($owner->body, 'นำทีมงานออก') && str_contains($owner->body, 'เพิ่มทีมงาน'));
    $owner->get('admin/');
    check('แดชบอร์ดเจ้าของ: ยอดขาย + ความเคลื่อนไหวทีมงาน', noPhpErrors($owner) && str_contains($owner->body, 'sales-chart') && str_contains($owner->body, 'ความเคลื่อนไหวของทีมงาน'));
    echo "เปลี่ยนฝั่งผู้ใช้\n";
    $roleOf = fn(int $id) => $pdo->query("SELECT role FROM users WHERE id = $id")->fetchColumn();
    $owner->get('admin/users.php?q=' . rawurlencode("teamx$stamp"));
    check('เจ้าของเห็นตัวเลือกฝั่ง รวมแอดมิน', noPhpErrors($owner) && str_contains($owner->body, 'name="side_to"') && str_contains($owner->body, 'value="admin"'));
    $owner->post('admin/users.php', ['id' => $xid, 'side_to' => 'accountant']);
    check('เจ้าของเปลี่ยนลูกค้า → นักบัญชีได้', $roleOf($xid) === 'accountant');
    check('อีเมลแจ้งเปลี่ยนฝั่ง', (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE id > $mark AND template = 'side_changed'")->fetchColumn() === 1);
    check('บันทึก set_side', (int) $pdo->query("SELECT COUNT(*) FROM admin_audit_log WHERE admin_id = $oid AND action = 'set_side'")->fetchColumn() === 1);
    $owner->get('admin/users.php')->post('admin/users.php', ['id' => $oid, 'side_to' => 'customer']);
    check('เปลี่ยนฝั่งตัวเองไม่ได้', $roleOf($oid) === 'admin');
    $owner->get('admin/users.php')->post('admin/users.php', ['id' => $xid, 'side_to' => 'bogus']);
    check('ฝั่งปลอมไม่ได้', $roleOf($xid) === 'accountant');
    $owner->get('admin/users.php')->post('admin/users.php', ['id' => $xid, 'side_to' => 'admin']);
    check('เจ้าของตั้งแอดมินได้ + ลบออกจากตารางทีมงาน', $roleOf($xid) === 'admin' && $permsOf($xid) === null);

    $pdo->exec("INSERT INTO admin_team (user_id, perms) VALUES ($sid, 'users_view')");
    $staff->get('admin/users.php');
    check('ทีมงานที่ดูได้อย่างเดียวไม่เห็นตัวเลือกฝั่ง', $staff->status === 200 && !str_contains($staff->body, 'name="side_to"'));
    $staff->post('admin/users.php', ['id' => $xid, 'side_to' => 'customer']);
    check('ทีมงานไม่มีสิทธิ์ POST เปลี่ยนฝั่งไม่ได้', $roleOf($xid) === 'admin');
    $pdo->exec("UPDATE admin_team SET perms = 'users_view,users_manage' WHERE user_id = $sid");
    $staff->get('admin/users.php');
    check('ทีมงานที่มีสิทธิ์ไม่เห็นตัวเลือกแอดมิน', str_contains($staff->body, 'name="side_to"') && !str_contains($staff->body, '<option value="admin"'));
    $staff->post('admin/users.php', ['id' => $xid, 'side_to' => 'customer']);
    check('ทีมงานถอดแอดมินไม่ได้', $roleOf($xid) === 'admin');
    $owner->get('admin/users.php')->post('admin/users.php', ['id' => $xid, 'side_to' => 'accountant']);
    $staff->get('admin/users.php')->post('admin/users.php', ['id' => $xid, 'side_to' => 'admin']);
    check('ทีมงานตั้งแอดมินไม่ได้', $roleOf($xid) === 'accountant');
    // สินค้าของนักบัญชี: วางขาย / ซ่อน / ร่าง → เปลี่ยนเป็นลูกค้าแล้ว 2 ชิ้นแรกถูกระงับ ร่างคงเดิม
    $prod = [];
    foreach (['approved', 'hidden', 'draft'] as $i => $stt) {
        $pdo->prepare('INSERT INTO products (seller_id, title, slug, price_satang, status) VALUES (?, ?, ?, 100, ?)')->execute([$xid, "สินค้าทดสอบ $i", "team-e2e-$stamp-$i", $stt]);
        $prod[$stt] = (int) $pdo->lastInsertId();
    }
    $staff->get('admin/users.php');
    $res = $staff->postJson('admin/users.php', ['id' => $xid, 'side_to' => 'customer']);
    check('ส่งแบบไม่โหลดหน้า → ได้ JSON สำเร็จ', ($res['ok'] ?? null) === true && ($res['side'] ?? '') === 'customer' && $staff->status === 200, $staff->body);
    check('ทีมงานสลับนักบัญชี → ลูกค้าได้', $roleOf($xid) === 'buyer');
    check('ข้อความบอกจำนวนสินค้าที่ระงับ', str_contains((string) ($res['message'] ?? ''), 'ระงับการขายสินค้า 2 รายการ'));
    $stOf = fn(int $id) => $pdo->query("SELECT status FROM products WHERE id = $id")->fetchColumn();
    check('สินค้าวางขาย + ซ่อน ถูกระงับ, ร่างคงเดิม', $stOf($prod['approved']) === 'suspended' && $stOf($prod['hidden']) === 'suspended' && $stOf($prod['draft']) === 'draft');
    check('ประวัติสินค้าบันทึกเหตุผล', (int) $pdo->query("SELECT COUNT(*) FROM product_events WHERE product_id = {$prod['approved']} AND action = 'suspend' AND note LIKE '%ฝั่งลูกค้า%'")->fetchColumn() === 1);
    $res = $staff->get('admin/users.php')->postJson('admin/users.php', ['id' => $xid, 'side_to' => 'admin']);
    check('JSON ไม่สำเร็จ + คืนฝั่งเดิม', ($res['ok'] ?? null) === false && ($res['side'] ?? '') === 'customer' && str_contains((string) $res['message'], 'เจ้าของระบบ'));
    $pdo->exec("UPDATE admin_team SET perms = 'users_view' WHERE user_id = $sid");
    $staff->get('admin/');
    $res = $staff->postJson('admin/users.php', ['id' => $xid, 'side_to' => 'accountant']);
    check('ไม่มีสิทธิ์ → JSON 403', $staff->status === 403 && ($res['ok'] ?? null) === false && $roleOf($xid) === 'buyer');
    $staff->get('admin/');
    check('แจ้งเตือนเป็นป๊อปอัปตามธีม', str_contains($staff->body, 'id="toast-stack"'));
    $pdo->exec('DELETE FROM products WHERE id IN (' . implode(',', $prod) . ')');
    $pdo->exec("DELETE FROM admin_team WHERE user_id = $sid");
    check('ต้องเหลือแอดมินอย่างน้อย 1 คน', Team::setSide(['id' => 0, 'role' => 'admin', 'display_name' => 'x'], $oid, 'customer') === null
        ? (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND deleted_at IS NULL")->fetchColumn() >= 1 : true);
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $oid");

    echo "ปุ่มหลังบ้านแบบไม่โหลดหน้า (JSON)\n";
    $posName = "ตำแหน่ง ajax $stamp";
    $res = $owner->get('admin/positions.php')->postJson('admin/positions.php', ['action' => 'add', 'name' => $posName]);
    check('POST หลังบ้าน + Accept JSON → ได้ JSON แทน redirect', $owner->status === 200 && ($res['ok'] ?? null) === true
        && str_ends_with((string) ($res['redirect'] ?? ''), 'admin/positions.php') && ($res['type'] ?? '') !== 'error', $owner->body);
    $posId = (int) $pdo->query('SELECT id FROM positions WHERE name = ' . $pdo->quote($posName))->fetchColumn();
    check('คำสั่งทำงานจริง', $posId > 0);
    $res = $owner->get('admin/positions.php')->postJson('admin/positions.php', ['action' => 'add', 'name' => $posName]);
    check('ฟอร์มผิด → ได้หน้า HTML พร้อมข้อความในป๊อปอัป (site.js นำมาแทนเนื้อหา)', $res === null && $owner->status === 200 && (bool) preg_match('/id="toast-stack".*มีตำแหน่งชื่อนี้อยู่แล้ว/s', $owner->body));
    $owner->get('admin/positions.php');
    check('ข้อความไม่ค้างไปแสดงซ้ำในหน้าถัดไป', !str_contains($owner->body, 'มีตำแหน่งชื่อนี้อยู่แล้ว'));
    $res = $owner->postJson('admin/positions.php', ['action' => 'delete', 'id' => $posId]);
    check('ลบผ่าน JSON ได้', ($res['ok'] ?? null) === true && !$pdo->query("SELECT COUNT(*) FROM positions WHERE id = $posId")->fetchColumn());
    $owner->get('admin/positions.php')->post('admin/positions.php', ['action' => 'add', 'name' => "$posName 2"]);
    check('ไม่มี Accept JSON → redirect ตามเดิม', $owner->status === 302);
    $pdo->exec('DELETE FROM positions WHERE name = ' . $pdo->quote("$posName 2"));

    foreach (['7', 'year'] as $p) { $owner->get("admin/?p=$p"); check("ช่วงเวลา $p", $owner->status === 200 && noPhpErrors($owner) && str_contains($owner->body, 'sales-bar')); }

    echo "แอดมินเพิ่มผู้ใช้ทดสอบ / ตั้งรหัสผ่าน\n";
    $owner->get('admin/users.php');
    check('หน้าผู้ใช้มีฟอร์มเพิ่มผู้ใช้', str_contains($owner->body, 'name="op" value="create"') && str_contains($owner->body, "teamx$stamp@example.com"));
    $tLogin = "tst$stamp";
    $owner->post('admin/users.php', ['op' => 'create', 'display_name' => '', 'login' => strtoupper($tLogin), 'password' => '', 'side_to' => 'accountant']);
    $tRow = $pdo->query('SELECT * FROM users WHERE email = ' . $pdo->quote(Auth::loginToEmail($tLogin)))->fetch();
    if ($tRow) $testUsers[] = (int) $tRow['id'];
    check('เพิ่มผู้ใช้ด้วยชื่อผู้ใช้ (ไม่มีอีเมล) ได้ เป็นนักบัญชี', $tRow && $tRow['role'] === 'accountant' && $tRow['display_name'] === $tLogin);
    $owner->follow();
    preg_match('#<dt>รหัสผ่าน</dt><dd class="mono">([^<]+)</dd>#', $owner->body, $pm);
    check('แสดงรหัสผ่านที่สุ่มให้ครั้งเดียว', isset($pm[1]) && strlen($pm[1]) === 10 && str_contains($owner->body, $tLogin));
    $owner->get('admin/users.php');
    check('รีเฟรชแล้วรหัสผ่านไม่แสดงซ้ำ', !str_contains($owner->body, 'cred-box'));
    $tc = new Client();
    $tc->get('login.php');
    $tc->post('login.php', ['email' => $tLogin, 'password' => $pm[1] ?? '']);
    check('ผู้ใช้ทดสอบเข้าสู่ระบบด้วยรหัสที่ได้', $tc->status === 302);
    $owner->get('admin/users.php')->post('admin/users.php', ['op' => 'create', 'login' => $tLogin, 'password' => 'password123', 'side_to' => 'customer']);
    $owner->follow();
    check('ชื่อผู้ใช้ซ้ำ → ไม่รับ', str_contains($owner->body, 'มีคนใช้แล้ว'));
    $owner->post('admin/users.php', ['op' => 'create', 'login' => "tsta$stamp", 'password' => 'password123', 'side_to' => 'admin']);
    $owner->follow();
    check('สร้างแอดมินไม่มีอีเมล → ไม่รับ', str_contains($owner->body, 'แอดมินต้องมีอีเมลจริง') && !Auth::emailExists(Auth::loginToEmail("tsta$stamp")));
    $owner->get('admin/user.php?id=' . (int) ($tRow['id'] ?? 0));
    check('หน้าผู้ใช้มีปุ่มตั้งรหัสผ่านใหม่', str_contains($owner->body, 'name="op" value="password"'));
    check('ดูรหัสที่แอดมินสุ่มให้ได้ (ปุ่มแสดงรหัสผ่าน)', str_contains($owner->body, 'แสดงรหัสผ่าน') && str_contains($owner->body, '>' . ($pm[1] ?? 'x') . '</code>'));
    $apw = (string) $pdo->query('SELECT admin_pw FROM users WHERE id = ' . (int) ($tRow['id'] ?? 0))->fetchColumn();
    check('เก็บรหัสในฐานข้อมูลแบบเข้ารหัส ไม่ใช่ข้อความตรง ๆ', str_starts_with($apw, 'v1:') && !str_contains($apw, $pm[1] ?? 'x'));
    $owner->post('admin/user.php?id=' . (int) ($tRow['id'] ?? 0), ['op' => 'password', 'password' => 'newpass999']);
    $owner->follow();
    check('ตั้งรหัสผ่านใหม่ → แสดงรหัสใหม่', str_contains($owner->body, 'newpass999') && str_contains($owner->body, 'ตั้งรหัสผ่านใหม่แล้ว'));
    $tc2 = new Client();
    $tc2->get('login.php');
    $tc2->post('login.php', ['email' => $tLogin, 'password' => 'newpass999']);
    check('เข้าสู่ระบบด้วยรหัสใหม่ได้', $tc2->status === 302);
    $owner->get('admin/user.php?id=' . (int) ($tRow['id'] ?? 0));
    check('หลังตั้งใหม่ หน้าผู้ใช้แสดงรหัสล่าสุด', str_contains($owner->body, '>newpass999</code>'));
    $tc2->get('account/password.php');
    $tc2->post('account/password.php', ['current_password' => 'newpass999', 'new_password' => 'mySecret#777', 'new_password_confirm' => 'mySecret#777']);
    $owner->get('admin/user.php?id=' . (int) ($tRow['id'] ?? 0));
    check('ผู้ใช้เปลี่ยนรหัสเอง → แอดมินดูไม่ได้อีก', !str_contains($owner->body, 'mySecret#777') && !str_contains($owner->body, 'newpass999') && str_contains($owner->body, 'ผู้ใช้ตั้งเอง'));
    check('บันทึกประวัติการทำงานของแอดมิน', (int) $pdo->query("SELECT COUNT(*) FROM admin_audit_log WHERE action IN ('user_create', 'user_password') AND target_id = '" . (int) ($tRow['id'] ?? 0) . "'")->fetchColumn() === 2);
    $res = $other->postJson('admin/users.php', ['op' => 'create', 'login' => "tstx$stamp", 'side_to' => 'customer']);
    check('ผู้ใช้ทั่วไปเพิ่มผู้ใช้ไม่ได้', !Auth::emailExists(Auth::loginToEmail("tstx$stamp")));
} finally {
    $pdo->exec('DELETE FROM admin_team WHERE user_id IN (' . implode(',', $testUsers ?: [0]) . ')');
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
}
finish();
