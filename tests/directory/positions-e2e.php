<?php
// ทดสอบแอดมินจัดการรายการตำแหน่งงานบัญชี + โลโก้ธนาคาร + ป้ายบทบาทบนหัวเว็บ
// รัน: php tests/directory/positions-e2e.php  (ต้องเปิด Apache + MySQL)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$mark = outbox_mark();
$testUsers = [];
$posName = "ตำแหน่งทดสอบ $stamp";
$posId = 0;
$register = function (Client $c, string $email) use ($pdo, &$testUsers): int {
    $c->get('register.php');
    test_register($c, ['display_name' => 'ทดสอบตำแหน่ง', 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    test_verify_email($email);
    return $id;
};

try {
    echo "สิทธิ์\n";
    $user = new Client();
    $uid = $register($user, "posu$stamp@example.com");
    $user->get('admin/positions.php');
    check('ผู้ใช้ทั่วไปเข้าหน้าตำแหน่งไม่ได้ (404)', $user->status === 404, (string) $user->status);
    $user->get('account/');
    $hdr = preg_match('/<header.*?<\/header>/s', $user->body, $hm) ? $hm[0] : '';
check('หัวเว็บไม่มีป้ายบทบาทข้างชื่อแล้ว', $user->status === 200 && $hdr !== '' && !str_contains($hdr, 'role-chip'));

    $admin = new Client();
    $aid = $register($admin, "posa$stamp@example.com");
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $aid");
    $admin->get('admin/positions.php');
    check('แอดมินเปิดหน้าตำแหน่งได้', $admin->status === 200 && noPhpErrors($admin) && str_contains($admin->body, 'ตำแหน่ง / งานบัญชีที่ทำได้'));
    check('เมนูซ้ายมี "ตำแหน่งงานบัญชี" และไฮไลต์อยู่', (bool) preg_match('/class="active"[^>]*>\s*<svg[^>]*>.*?<\/svg>ตำแหน่งงานบัญชี/s', $admin->body));

    echo "เพิ่ม / แก้ / เรียง / ลบ\n";
    $before = count(Providers::positions());
    $admin->get('admin/positions.php')->post('admin/positions.php', ['action' => 'add', 'name' => '   ']);
    check('ชื่อว่าง → ไม่เพิ่ม', count(Providers::positions()) === $before && str_contains($admin->body, 'กรุณากรอกชื่อตำแหน่ง'));
    $admin->get('admin/positions.php')->post('admin/positions.php', ['action' => 'add', 'name' => "  $posName  "]);
    $posId = (int) $pdo->query('SELECT id FROM positions WHERE name = ' . $pdo->quote($posName))->fetchColumn();
    check('เพิ่มตำแหน่งได้ (ตัดช่องว่างหัวท้าย)', $admin->status === 302 && $posId > 0);
    $ids = array_map('intval', array_column(Providers::positions(), 'id'));
    check('ตำแหน่งใหม่อยู่ท้ายรายการ', end($ids) === $posId);
    $admin->get('admin/positions.php')->post('admin/positions.php', ['action' => 'add', 'name' => $posName]);
    check('ชื่อซ้ำ → ไม่เพิ่ม', str_contains($admin->body, 'มีตำแหน่งชื่อนี้อยู่แล้ว'));

    $admin->get('admin/positions.php')->post('admin/positions.php', ['action' => 'up', 'id' => $posId]);
    $ids = array_map('intval', array_column(Providers::positions(), 'id'));
    check('เลื่อนขึ้น 1 ตำแหน่ง', $ids[count($ids) - 2] === $posId);
    $admin->get('admin/positions.php')->post('admin/positions.php', ['action' => 'down', 'id' => $posId]);
    $ids = array_map('intval', array_column(Providers::positions(), 'id'));
    check('เลื่อนลงกลับที่เดิม', end($ids) === $posId);

    $admin->get('admin/positions.php')->post('admin/positions.php', ['action' => 'rename', 'id' => $posId, 'name' => "$posName (แก้)"]);
    check('แก้ชื่อได้', $pdo->query("SELECT name FROM positions WHERE id = $posId")->fetchColumn() === "$posName (แก้)");

    // ผู้ใช้เลือกตำแหน่งใหม่ในฟอร์ม → เห็นในฟอร์ม + กรองในทำเนียบได้
    $user->get('account/provider.php');
    check('ตำแหน่งใหม่ขึ้นในฟอร์มผู้ให้บริการ', str_contains($user->body, e("$posName (แก้)")));
    test_make_provider($uid);
    $pdo->exec("INSERT INTO provider_positions (user_id, position_id) VALUES ($uid, $posId)");
    $admin->get('admin/positions.php');
    check('แสดงจำนวนผู้เลือก', (bool) preg_match('/position=' . $posId . '"[^>]*>1 คน/', $admin->body));

    $admin->get('admin/positions.php')->post('admin/positions.php', ['action' => 'delete', 'id' => $posId]);
    check('ลบตำแหน่งที่มีคนเลือกได้ และเอาออกจากโปรไฟล์', !$pdo->query("SELECT 1 FROM positions WHERE id = $posId")->fetchColumn()
        && !$pdo->query("SELECT 1 FROM provider_positions WHERE position_id = $posId")->fetchColumn());
    check('ตำแหน่งอื่นของผู้ใช้ยังอยู่', count(Providers::positionIds($uid)) === 1);
    $posId = 0;
    $admin->get('admin/positions.php')->post('admin/positions.php', ['action' => 'add', 'name' => 'x'], false);
    check('ไม่มี CSRF token → 403', $admin->status === 403);

    echo "แอดมินเห็นข้อมูลทั้งหมด\n";
    foreach (['admin/users.php', 'admin/user.php?id=' . $uid, 'admin/products.php'] as $pg) {
        $user->get($pg);
        check("ผู้ใช้ทั่วไปเปิด $pg ไม่ได้ (404)", $user->status === 404, (string) $user->status);
    }
    $admin->get('admin/users.php');
    check('หน้าผู้ใช้ทั้งหมดโหลดได้', $admin->status === 200 && noPhpErrors($admin) && str_contains($admin->body, 'admin/user.php?id=' . $uid));
    $nid = (string) $pdo->query("SELECT national_id FROM provider_profiles WHERE user_id = $uid")->fetchColumn();
    $admin->get('admin/users.php?q=' . $nid);
    check('ค้นหาด้วยเลขบัตรประชาชนเจอ', substr_count($admin->body, 'admin/user.php?id=') === 1 && str_contains($admin->body, 'admin/user.php?id=' . $uid));
    $admin->get('admin/users.php?side=admin');
    check('กรองเฉพาะแอดมิน (ไม่มีผู้ใช้ทั่วไป)', str_contains($admin->body, 'admin/user.php?id=' . $aid) && !str_contains($admin->body, 'admin/user.php?id=' . $uid . '"'));
    $admin->get('admin/user.php?id=' . $uid);
    check('หน้าข้อมูลผู้ใช้แสดงเลขบัตรเต็ม ที่อยู่ และรูปแบบงาน', $admin->status === 200 && noPhpErrors($admin) && str_contains($admin->body, $nid) && str_contains($admin->body, '1/1 ถนนทดสอบ') && str_contains($admin->body, 'work-badge'));
    $admin->get('admin/user.php?id=999999999');
    check('ผู้ใช้ที่ไม่มีอยู่ → 404', $admin->status === 404);
    $admin->get('admin/user.php?id=' . (int) $pdo->query("SELECT id FROM users WHERE email = 'demo1@example.com'")->fetchColumn());
    check('หน้าข้อมูล demo1 แสดงสำนักงาน บัญชีรับเงิน และสินค้า', noPhpErrors($admin) && str_contains($admin->body, 'ดีเอ็น แอคเคาน์ติ้ง') && str_contains($admin->body, 'bank-badge') && str_contains($admin->body, 'สินค้าที่ลงขาย'));
    $admin->get('admin/products.php');
    $allProducts = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    check('หน้าสินค้าทั้งหมดโหลดได้ (รวมทุกสถานะ)', $admin->status === 200 && noPhpErrors($admin) && str_contains($admin->body, "ทั้งหมด $allProducts"));
    $admin->get('admin/products.php?status=approved');
    check('กรองสถานะวางขายได้', noPhpErrors($admin) && substr_count($admin->body, 'class="badge status-approved"') === min(50, (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'approved'")->fetchColumn()));
    $admin->get('admin/');
    check('การ์ดผู้ใช้ทั้งหมดในแดชบอร์ดลิงก์ไปหน้าผู้ใช้', str_contains($admin->body, 'href="' . url('admin/users.php') . '"'));
    check('หน้าแรกแอดมิน = ภาพรวมทั้งระบบ', noPhpErrors($admin) && str_contains($admin->body, 'ov-grid') && str_contains($admin->body, 'aria-current="page"'));
    $admin->get('account/');
    check('แอดมินเปิด account/ → ไปหน้าภาพรวมหลังบ้าน', $admin->status === 302 && str_ends_with((string) $admin->location, 'admin/'), (string) $admin->location);
    $admin->get('account/name.php');
    check('หน้าตั้งค่าบัญชีของแอดมินใช้เมนูหลังบ้าน', $admin->status === 200 && noPhpErrors($admin) && str_contains($admin->body, 'adm-side'));

    echo "แอดมิน: สำนักงานบัญชี\n";
    $pdo->prepare("INSERT INTO accountant_profiles (user_id, office_name, slug, province, license_cpa) VALUES (?, ?, ?, 'กรุงเทพมหานคร', ?)")
        ->execute([$uid, "สำนักงานทดสอบ $stamp", "office-test-$stamp", "CPA$stamp"]);
    $ofc = (int) $pdo->lastInsertId();
    $ofcRow = 'name="id" value="' . $ofc . '"';
    $ofcTab = fn(string $state) => $admin->get("admin/?tab=accountants&state=$state&q=CPA$stamp");
    $ofcTab('todo');
    check('ค้นด้วยเลขใบอนุญาตเจอในแท็บรอตรวจ', $admin->status === 200 && noPhpErrors($admin) && str_contains($admin->body, $ofcRow) && str_contains($admin->body, 'พบ 1 สำนักงาน'));
    $admin->post('admin/', ['action' => 'verify_accountant', 'tab' => 'accountants', 'id' => $ofc, 'back' => url('admin/') . '?tab=accountants&state=todo']);
    check('ยืนยันสำนักงานแล้วกลับมาที่ตัวกรองเดิม', (int) $pdo->query("SELECT is_verified FROM accountant_profiles WHERE id = $ofc")->fetchColumn() === 1 && str_ends_with((string) $admin->location, 'state=todo'), (string) $admin->location);
    $ofcTab('todo');
    check('ยืนยันแล้วหายจากแท็บรอตรวจ', !str_contains($admin->body, $ofcRow));
    $ofcTab('verified');
    check('ยืนยันแล้วอยู่ในแท็บยืนยันแล้ว', str_contains($admin->body, $ofcRow));
    $admin->post('admin/', ['action' => 'plan', 'tab' => 'accountants', 'id' => $ofc, 'plan' => 'pro', 'back' => 'https://example.com/']);
    check('เปลี่ยนแพ็กเกจได้ และไม่พาออกนอกเว็บ', $pdo->query("SELECT plan FROM accountant_profiles WHERE id = $ofc")->fetchColumn() === 'pro' && !str_contains((string) $admin->location, 'example.com'));

    echo "โลโก้ธนาคาร\n";
    $missing = array_filter(array_keys(Shop::banks()), fn($c) => !Shop::bankIcon($c)['logo']);
    check('มีโลโก้จริงครบทุกธนาคาร', !$missing, implode(',', $missing));
    $guest = new Client();
    $guest->get('assets/banks/KBANK.png');
    check('ไฟล์โลโก้เปิดผ่านเว็บได้ (PNG)', $guest->status === 200 && str_starts_with($guest->body, "\x89PNG"));
    check('bankBadge ใช้รูปโลโก้', str_contains(Shop::bankBadge('SCB'), '<img class="bank-ico" src="') && str_contains(Shop::bankBadge('SCB'), 'banks/SCB.png'));
} finally {
    if ($posId) { $pdo->exec("DELETE FROM provider_positions WHERE position_id = $posId"); $pdo->exec("DELETE FROM positions WHERE id = $posId"); }
    $pdo->exec("DELETE FROM positions WHERE name LIKE " . $pdo->quote("ตำแหน่งทดสอบ $stamp%"));
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
}
finish();
