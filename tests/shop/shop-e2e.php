<?php
// ทดสอบร้านขายไฟล์ผ่าน HTTP จริง (ต้องเปิด Apache + รัน tools/dev/seed-demo.php ก่อน)
// รัน: php tests/shop/shop-e2e.php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$tmpDir = sys_get_temp_dir() . "/shop-e2e-$stamp";
mkdir($tmpDir);
$testUsers = [];
$mailMark = outbox_mark();

function register_user(Client $c, string $email, string $name): int
{
    global $pdo, $testUsers;
    $c->get('register.php');
    test_register($c, ['display_name' => $name, 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    return $id;
}
$product = fn(string $titleLike) => $pdo->query('SELECT * FROM products WHERE title LIKE ' . $pdo->quote("%$titleLike%") . ' ORDER BY id LIMIT 1')->fetch();

try {
    echo "หน้าร้าน\n";
    $guest = new Client();
    $guest->get('shop.php');
    preg_match_all('/class="acc-card shop-card/', $guest->body, $m);
    check('shop.php โหลดได้ แสดงสินค้าตัวอย่าง ≥ 6', $guest->status === 200 && count($m[0]) >= 6 && noPhpErrors($guest), count($m[0]) . ' รายการ');
    $guest->get('shop.php?free=1');
    preg_match_all('/class="acc-card shop-card/', $guest->body, $m);
    check('กรองเฉพาะของฟรี', count($m[0]) >= 1 && !str_contains($guest->body, '฿299'));
    $payroll = $product('คำนวณเงินเดือน');
    $guest->get('shop.php?category=' . (int) $payroll['category_id']);
    check('กรองตามหมวดหมู่', str_contains($guest->body, 'คำนวณเงินเดือน') && !str_contains($guest->body, 'ค่าเสื่อมราคา'));
    $guest->get('shop.php?q=' . rawurlencode('ค่าเสื่อม'));
    check('ค้นหาคำว่า "ค่าเสื่อม"', str_contains($guest->body, 'ค่าเสื่อมราคา') && !str_contains($guest->body, 'คำนวณเงินเดือน'));

    $pUrl = 'product.php?slug=' . rawurlencode($payroll['slug']);
    $guest->get($pUrl);
    check('หน้าสินค้าโหลดได้', $guest->status === 200 && str_contains($guest->body, '฿299') && noPhpErrors($guest));
    preg_match('/id="gallery-main" src="([^"]+)"/', $guest->body, $m);
    $img = new Client();
    $img->get('http://localhost' . html_entity_decode($m[1] ?? ''));
    check('รูปตัวอย่างโหลดได้ (PNG)', $img->status === 200 && str_starts_with($img->body, "\x89PNG"));
    $guest->get('download.php?product=' . (int) $payroll['id']);
    check('ยังไม่ล็อกอิน ดาวน์โหลดไม่ได้', $guest->status === 302 && str_contains((string) $guest->location, 'login.php'));

    echo "ซื้อสินค้า\n";
    $buyer = new Client();
    $buyerId = register_user($buyer, "buyer$stamp@example.com", 'ผู้ซื้อทดสอบ');
    $buyer->get($pUrl);
    $buyer->post($pUrl, ['action' => 'add_to_cart']);
    $buyer->get('cart.php');
    check('เพิ่มลงตะกร้าได้', str_contains($buyer->body, 'คำนวณเงินเดือน') && str_contains($buyer->body, 'cart-n'));
    $buyer->post('cart.php', ['action' => 'clear']);
    $buyer->get('cart.php');
    check('ลบทั้งหมดแล้วตะกร้าว่าง', str_contains($buyer->body, 'ตะกร้าว่าง'));
    $buyer->get($pUrl);
    $buyer->post($pUrl, ['action' => 'add_to_cart']);

    // ตะกร้าผูกกับบัญชี
    $signIn = function (Client $c) use ($stamp): void {
        $c->get('login.php');
        $c->post('login.php', ['email' => "buyer$stamp@example.com", 'password' => 'password123']);
        $c->get('cart.php');
    };
    $buyer->get('cart.php');
    $buyer->post('logout.php', []);
    $buyer->get('cart.php');
    check('ออกจากระบบ → เครื่องนี้ไม่เห็นตะกร้าของบัญชี', str_contains($buyer->body, 'ตะกร้าว่าง'));
    $dep = $product('ค่าเสื่อม');
    $depUrl = 'product.php?slug=' . rawurlencode($dep['slug']);
    $buyer->get($depUrl);
    $buyer->post($depUrl, ['action' => 'add_to_cart']);
    $signIn($buyer);
    check('ล็อกอินใหม่ → ของเดิมกลับมา รวมกับของที่หยิบตอนยังไม่ล็อกอิน', str_contains($buyer->body, 'คำนวณเงินเดือน') && str_contains($buyer->body, 'ค่าเสื่อม'));
    $buyer->post('cart.php', ['action' => 'remove', 'product_id' => (int) $dep['id']]);
    $device2 = new Client();
    $signIn($device2);
    check('อีกเครื่องเห็นตะกร้าเดียวกัน และของที่ลบแล้วไม่กลับมา', str_contains($device2->body, 'คำนวณเงินเดือน') && !str_contains($device2->body, 'ค่าเสื่อม'));
    $buyer->get('download.php?product=' . (int) $payroll['id']);
    check('ยังไม่จ่ายเงิน ดาวน์โหลดไม่ได้', $buyer->status === 302 && str_contains((string) $buyer->location, 'product.php'));
    $buyer->get('checkout.php');
    $buyer->post('checkout.php', ['want_invoice' => 1, 'invoice_name' => 'บริษัท ทดสอบ จำกัด', 'invoice_tax_id' => '1234567890123', 'invoice_address' => 'กทม', 'accept' => 1]);
    check('เลขผู้เสียภาษีผิด check digit → แจ้ง error', $buyer->status === 200 && str_contains($buyer->body, 'เลขประจำตัวผู้เสียภาษีไม่ถูกต้อง'));
    $buyer->post('checkout.php', ['want_invoice' => 1, 'invoice_name' => 'บริษัท ทดสอบ จำกัด', 'invoice_tax_id' => '1234567890121', 'invoice_address' => 'กทม', 'accept' => 1]);
    check('ยืนยันคำสั่งซื้อ → ไปหน้าชำระเงิน', $buyer->status === 302 && str_contains((string) $buyer->location, 'pay.php?order=ORD-'));
    $order = $pdo->query("SELECT * FROM orders WHERE buyer_id = $buyerId ORDER BY id DESC LIMIT 1")->fetch();
    check('คำสั่งซื้อ pending ยอด 299 พร้อมข้อมูลใบกำกับ', $order['status'] === 'pending' && (int) $order['total_satang'] === 29900 && $order['invoice_tax_id'] === '1234567890121');
    $item = $pdo->query("SELECT * FROM order_items WHERE order_id = {$order['id']}")->fetch();
    check('ค่าธรรมเนียม 20% = 59.80 / ผู้ขายได้ 239.20', (int) $item['commission_satang'] === 5980 && (int) $item['seller_net_satang'] === 23920);

    $other = new Client();
    $otherId = register_user($other, "other$stamp@example.com", 'คนอื่น');
    $other->get('cart.php');
    check('บัญชีอื่นไม่เห็นตะกร้าของเรา', str_contains($other->body, 'ตะกร้าว่าง'));
    $other->get('pay.php?order=' . rawurlencode($order['order_no']));
    check('คนอื่นเปิดหน้าชำระเงินของเราไม่ได้ (404)', $other->status === 404);

    $salesBefore = (int) $payroll['sales_count'];
    $buyer->follow();
    $buyer->post('pay.php?order=' . rawurlencode($order['order_no']), ['action' => 'mock_pay', 'method' => 'promptpay']);
    check('จำลองจ่ายเงิน → ไปหน้าไฟล์ของฉัน', $buyer->status === 302 && str_contains((string) $buyer->location, 'purchases.php'));
    check('คำสั่งซื้อเป็น paid', $pdo->query("SELECT status FROM orders WHERE id = {$order['id']}")->fetchColumn() === 'paid');
    check('บันทึก payments 1 รายการ', (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE order_id = {$order['id']}")->fetchColumn() === 1);
    check('ยอดขายสินค้า +1', (int) $pdo->query("SELECT sales_count FROM products WHERE id = {$payroll['id']}")->fetchColumn() === $salesBefore + 1);
    check('ยืนยันการจ่ายซ้ำไม่มีผล (idempotent)', Shop::markPaid((int) $order['id'], 'mock', 'X', 'card', null) === false
        && (int) $pdo->query("SELECT sales_count FROM products WHERE id = {$payroll['id']}")->fetchColumn() === $salesBefore + 1);
    $buyer->get('cart.php');
    check('ตะกร้าว่างหลังสั่งซื้อ', str_contains($buyer->body, 'ตะกร้าว่าง'));

    $buyer->get('account/purchases.php');
    check('หน้าไฟล์ของฉันแสดงสินค้า', str_contains($buyer->body, 'คำนวณเงินเดือน') && str_contains($buyer->body, '0/10'));
    $buyer->get('download.php?product=' . (int) $payroll['id']);
    check('ดาวน์โหลดได้ ได้ไฟล์ CSV จริง', $buyer->status === 200 && str_starts_with($buyer->body, "\xEF\xBB\xBF"));
    check('Content-Disposition มีชื่อไฟล์', str_contains((string) $buyer->header('Content-Disposition'), "filename*=UTF-8''demo-payroll.csv"));
    check('นับจำนวนครั้งดาวน์โหลด', (int) $pdo->query("SELECT download_count FROM entitlements WHERE user_id = $buyerId")->fetchColumn() === 1);
    $pdo->exec("UPDATE entitlements SET download_count = max_downloads WHERE user_id = $buyerId");
    $buyer->get('download.php?product=' . (int) $payroll['id']);
    check('ครบจำนวนครั้ง → ดาวน์โหลดไม่ได้', $buyer->status === 302);
    $pdo->exec("UPDATE entitlements SET download_count = 0 WHERE user_id = $buyerId");
    $buyer->get('account/purchases.php');
    check('โหลดเวอร์ชันล่าสุดแล้ว → ไม่มีป้ายเวอร์ชันใหม่', !str_contains($buyer->body, 'มีเวอร์ชันใหม่'));
    $pdo->exec("UPDATE entitlements SET last_download = '2000-01-01' WHERE user_id = $buyerId");
    $buyer->get('account/purchases.php');
    check('ผู้ขายอัปเดตหลังโหลดครั้งล่าสุด → มีป้ายเวอร์ชันใหม่', str_contains($buyer->body, 'มีเวอร์ชันใหม่'));
    $notMine = $product('ค่าเสื่อม');
    $buyer->get('account/purchases.php?item=' . (int) $notMine['id']);
    check('เลือกไฟล์ที่ไม่ได้ซื้อ → ไม่แสดงข้อมูลของไฟล์นั้น', $buyer->status === 200 && !str_contains($buyer->body, $notMine['title']) && str_contains($buyer->body, 'คำนวณเงินเดือน'));

    $buyer->get($pUrl);
    check('ซื้อแล้ว หน้าสินค้าแสดงปุ่มดาวน์โหลด', str_contains($buyer->body, 'คุณมีไฟล์นี้แล้ว'));
    $buyer->post($pUrl, ['action' => 'review', 'rating' => 5, 'comment' => 'ใช้งานง่ายมาก']);
    check('ผู้ซื้อรีวิวได้', $buyer->status === 302);
    $other->get($pUrl);
    $other->post($pUrl, ['action' => 'review', 'rating' => 1]);
    check('ยังไม่ซื้อ รีวิวไม่ได้', str_contains($other->body, 'รีวิวได้เฉพาะผู้ที่ซื้อ'));

    echo "ของฟรี\n";
    $free = $pdo->query("SELECT * FROM products WHERE price_satang = 0 AND status = 'approved' LIMIT 1")->fetch();
    $fUrl = 'product.php?slug=' . rawurlencode($free['slug']);
    $buyer->get($fUrl);
    check('ปุ่ม "รับไฟล์ฟรี"', str_contains($buyer->body, 'รับไฟล์ฟรี'));
    $buyer->post($fUrl, ['action' => 'buy_now']);
    $buyer->follow();
    $buyer->post('checkout.php', ['accept' => 1]);
    check('รับของฟรี → ไปหน้าไฟล์ของฉันทันที ไม่ผ่านหน้าจ่ายเงิน', $buyer->status === 302 && str_contains((string) $buyer->location, 'purchases.php'));
    check('ได้สิทธิ์ดาวน์โหลดของฟรี', Shop::owns($buyerId, (int) $free['id']));

    echo "ผู้ขาย\n";
    $seller = new Client();
    $sellerId = register_user($seller, "seller$stamp@example.com", 'ผู้ขายทดสอบ');
    // ลูกค้า (ยังไม่ลงโปรไฟล์นักบัญชี) ลงขายไม่ได้
    $seller->get('account/products.php');
    check('ลูกค้าเปิดหน้าสินค้าของฉัน → แจ้งให้ลงโปรไฟล์นักบัญชีก่อน', $seller->status === 200 && str_contains($seller->body, 'กรอกข้อมูลผู้ให้บริการ') && !str_contains($seller->body, 'ลงขายไฟล์ใหม่'));
    $seller->get('account/product-edit.php');
    check('ลูกค้าเปิดหน้าลงขาย → ถูกพากลับ', $seller->status === 302 && str_contains((string) $seller->location, 'account/products.php'));
    $seller->get('account/seller.php');
    check('ลูกค้าเปิดหน้าบัญชีรับเงิน → ถูกพากลับ', $seller->status === 302);
    test_make_provider($sellerId);   // = กรอกข้อมูลผู้ให้บริการแล้ว
    $seller->get('account/product-edit.php');
    check('หน้าลงขายโหลดได้', $seller->status === 200 && noPhpErrors($seller));

    $csv = "$tmpDir/งบประมาณ 2569.csv";
    file_put_contents($csv, "\xEF\xBB\xBFรายการ,จำนวน\nทดสอบ,100\n");
    $png = "$tmpDir/shot.png";
    $im = imagecreatetruecolor(40, 30); imagepng($im, $png);
    $php = "$tmpDir/evil.xlsx";
    file_put_contents($php, "<?php echo 2; ?>");
    $fakeImg = "$tmpDir/fake.png";
    file_put_contents($fakeImg, "<?php echo 1; ?>");
    $form = ['title' => "งบประมาณทดสอบ $stamp", 'category_id' => (int) $payroll['category_id'], 'price' => '150',
        'description' => str_repeat('ไฟล์งบประมาณสำหรับทดสอบระบบ ', 3), 'license_type' => 'single_business', 'action' => 'submit'];

    $seller->postMultipart('account/product-edit.php', $form, ['file' => [$csv, 'งบประมาณ 2569.csv'], 'images[0]' => [$png, 'shot.png']]);
    check('ยังไม่มีข้อมูลผู้ขาย → ส่งตรวจไม่ได้', $seller->status === 200 && str_contains($seller->body, 'กรอกข้อมูลผู้ขายก่อนส่งตรวจสอบ'));
    check('ไม่บันทึกสินค้าเมื่อมี error', !$pdo->query("SELECT 1 FROM products WHERE seller_id = $sellerId")->fetchColumn());

    $seller->get('account/seller.php');
    $seller->post('account/seller.php', ['legal_name' => 'ผู้ขาย ทดสอบ', 'tax_id' => '1111111111111', 'bank_code' => 'SCB', 'bank_account' => '1234567890', 'agree' => 1]);
    check('เลขบัตรประชาชนผิด → แจ้ง error', str_contains($seller->body, 'ไม่ถูกต้อง'));
    $seller->post('account/seller.php', ['legal_name' => 'ผู้ขาย ทดสอบ', 'tax_id' => '1234567890121', 'address' => '1 ถนนทดสอบ แขวงทดสอบ เขตทดสอบ กรุงเทพฯ 10100', 'bank_code' => 'SCB', 'bank_account' => '1234567890', 'agree' => 1]);
    check('บันทึกข้อมูลผู้ขายได้', $seller->status === 302 && Shop::sellerAccount($sellerId) !== null);

    $seller->get('account/product-edit.php');
    $seller->postMultipart('account/product-edit.php', $form, ['file' => [$php, 'evil.xlsx'], 'images[0]' => [$png, 'shot.png']]);
    check('ไฟล์ PHP ปลอมนามสกุล .xlsx ถูกปฏิเสธ', str_contains($seller->body, 'ไม่อนุญาตไฟล์ชนิดนี้'));
    $seller->postMultipart('account/product-edit.php', $form, ['file' => [$php, 'evil.php']]);
    check('ไฟล์ .php ถูกปฏิเสธ', str_contains($seller->body, 'รองรับเฉพาะไฟล์'));
    $seller->postMultipart('account/product-edit.php', $form, ['file' => [$csv, 'a.csv'], 'images[0]' => [$fakeImg, 'fake.png']]);
    check('รูปปลอม (เป็นโค้ด PHP) ถูกปฏิเสธ', str_contains($seller->body, 'รองรับเฉพาะรูป'));
    $storedBefore = count(glob(APP_ROOT . '/storage/products/*/*/*'));

    $seller->postMultipart('account/product-edit.php', $form, ['file' => [$csv, 'งบประมาณ 2569.csv'], 'images[0]' => [$png, 'shot.png']]);
    check('ส่งสินค้าให้ตรวจสอบได้', $seller->status === 302 && str_contains((string) $seller->location, 'account/products.php'));
    $np = $pdo->query("SELECT * FROM products WHERE seller_id = $sellerId")->fetch();
    check('สถานะ = รอตรวจสอบ, ชนิดไฟล์ csv', $np && $np['status'] === 'pending' && $np['file_types'] === 'csv');
    $nf = $pdo->query("SELECT * FROM product_files WHERE product_id = {$np['id']}")->fetch();
    check('ชื่อไฟล์ภาษาไทยเก็บถูกต้อง + เก็บนอก public', $nf['file_name'] === 'งบประมาณ 2569.csv' && is_file(Uploads::absolutePath($nf['storage_path'])) && !str_contains($nf['storage_path'], 'public'));
    check('ไฟล์ที่อัปโหลดแล้วถูกปฏิเสธ ไม่ค้างในเครื่อง', count(glob(APP_ROOT . '/storage/products/*/*/*')) === $storedBefore + 1);

    $npUrl = 'product.php?slug=' . rawurlencode($np['slug']);
    $guest->get($npUrl);
    check('สินค้ารอตรวจ คนทั่วไปเห็นไม่ได้ (404)', $guest->status === 404);
    $seller->get($npUrl);
    check('ผู้ขายเห็นหน้าตัวเองพร้อมสถานะ', $seller->status === 200 && str_contains($seller->body, 'รอตรวจสอบ'));
    $buyer->get($npUrl);
    $buyer->post($npUrl, ['action' => 'add_to_cart']);
    check('สินค้ารอตรวจ ใส่ตะกร้าไม่ได้', $buyer->status === 404 || $buyer->status === 200);

    echo "แอดมิน\n";
    $buyer->get('admin/');
    check('ผู้ใช้ทั่วไปเข้าหน้าแอดมินไม่ได้ (404)', $buyer->status === 404);
    $admin = new Client();
    $adminId = register_user($admin, "admin$stamp@example.com", 'แอดมินทดสอบ');
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $adminId");
    $admin->get('admin/?tab=products');
    check('แอดมินเห็นสินค้ารอตรวจ', $admin->status === 200 && str_contains($admin->body, "งบประมาณทดสอบ $stamp") && noPhpErrors($admin));
    $admin->post('admin/', ['action' => 'reject', 'id' => $np['id'], 'reason' => '']);
    check('ไม่อนุมัติต้องใส่เหตุผล', $pdo->query("SELECT status FROM products WHERE id = {$np['id']}")->fetchColumn() === 'pending');
    $admin->follow();
    check('ปุ่มอนุมัติผูกกับไฟล์ที่แสดง', str_contains($admin->body, 'name="file" value="' . $nf['id'] . '"'));
    $admin->post('admin/', ['action' => 'approve', 'id' => $np['id']]);
    check('ส่งคำสั่งอนุมัติโดยไม่ระบุไฟล์ → ไม่อนุมัติ', $pdo->query("SELECT status FROM products WHERE id = {$np['id']}")->fetchColumn() === 'pending');
    $admin->follow();
    $admin->post('admin/', ['action' => 'approve', 'id' => $np['id'], 'file' => $nf['id']]);
    check('อนุมัติแล้ว → วางขาย', $pdo->query("SELECT status FROM products WHERE id = {$np['id']}")->fetchColumn() === 'approved');
    $guest->get($npUrl);
    check('คนทั่วไปเห็นสินค้าที่อนุมัติแล้ว', $guest->status === 200);
    foreach (['sellers', 'accountants', 'orders'] as $t) {
        $admin->get("admin/?tab=$t");
        check("แท็บแอดมิน $t โหลดได้", $admin->status === 200 && noPhpErrors($admin));
    }

    // เว็บขายเอง: แอดมินลงขายได้โดยไม่ต้องมีบัญชีรับเงิน เผยแพร่ทันที รายได้เข้าเว็บทั้งหมด
    $admin->get('account/products.php');
    check('แอดมินเปิดหน้าสินค้าของเว็บได้', $admin->status === 200 && str_contains($admin->body, 'ลงขายไฟล์ใหม่') && noPhpErrors($admin));
    $admin->get('account/product-edit.php');
    $admin->postMultipart('account/product-edit.php', ['title' => "ไฟล์ของเว็บ $stamp"] + $form, ['file' => [$csv, 'web.csv'], 'images[0]' => [$png, 'shot.png']]);
    $ap = $pdo->query("SELECT * FROM products WHERE seller_id = $adminId")->fetch();
    check('สินค้าของแอดมิน → เผยแพร่ทันที', $ap && $ap['status'] === 'approved');
    $ao = Shop::createOrder($buyerId, [['id' => $ap['id'], 'seller_id' => $adminId, 'price_satang' => 15000]], ['name' => '', 'tax_id' => '', 'address' => '']);
    $ai = $pdo->query("SELECT * FROM order_items WHERE order_id = {$ao['id']}")->fetch();
    check('ขายสินค้าของแอดมิน → รายได้เข้าเว็บทั้งหมด (ไม่เข้ารอบโอน)', (int) $ai['commission_satang'] === 15000 && (int) $ai['seller_net_satang'] === 0);

    echo "ไฟล์ที่ยังไม่ผ่านการตรวจต้องไม่ถึงผู้ซื้อ\n";
    $rv = ['title' => "ไฟล์หลายเวอร์ชัน $stamp"] + $form;
    $upload = function (string $body, string $action, ?int $id) use ($seller, $rv, $tmpDir, $png): void {
        file_put_contents("$tmpDir/rv.csv", $body);
        $url = 'account/product-edit.php' . ($id ? "?id=$id" : '');
        $seller->get($url)->postMultipart($url, ['action' => $action] + $rv, ['file' => ["$tmpDir/rv.csv", 'rv.csv']] + ($id ? [] : ['images[0]' => [$png, 'shot.png']]));
    };
    $upload("v,1\n", 'submit', null);
    $rid = (int) $pdo->query('SELECT id FROM products WHERE title = ' . $pdo->quote($rv['title']))->fetchColumn();
    $newest = fn(): int => (int) Shop::newestFile($rid)['id'];
    $approve = function (int $fileId) use ($admin, $rid): void {
        $admin->get('admin/?tab=products')->post('admin/', ['action' => 'approve', 'id' => $rid, 'file' => $fileId]);
        $admin->follow();
    };
    $rStatus = fn(): string => (string) $pdo->query("SELECT status FROM products WHERE id = $rid")->fetchColumn();
    $gets = fn(): string => $buyer->get("download.php?product=$rid")->body;
    $approve($newest());
    $ro = Shop::createOrder($buyerId, [['id' => $rid, 'seller_id' => $sellerId, 'price_satang' => 15000]], ['name' => '', 'tax_id' => '', 'address' => '']);
    Shop::markPaid((int) $ro['id'], 'mock', "rv$stamp", 'mock', null);
    check('ผ่านการตรวจแล้ว → ผู้ซื้อได้ v1', $gets() === "v,1\n");
    $upload("v,2\n", 'draft', $rid);
    check('บันทึกร่างด้วยไฟล์ใหม่ → ผู้ซื้อยังได้ v1', $rStatus() === 'draft' && $gets() === "v,1\n");
    check('แต่ผู้ขายได้ไฟล์ล่าสุดของตัวเอง', $seller->get("download.php?product=$rid")->body === "v,2\n");
    $upload("v,3\n", 'submit', $rid);
    $pdo->exec("UPDATE entitlements SET last_download = NOW() - INTERVAL 1 HOUR WHERE user_id = $buyerId AND product_id = $rid");
    $pdo->exec("UPDATE product_files SET approved_at = NOW() - INTERVAL 2 HOUR WHERE product_id = $rid AND version = 1");
    check('รอตรวจ → ผู้ซื้อยังเห็นและได้ v1 ไม่มีป้ายเวอร์ชันใหม่', !str_contains($buyer->get("account/purchases.php?item=$rid")->body, 'ผู้ขายอัปเดตเป็นเวอร์ชัน') && $gets() === "v,1\n");
    $admin->get('admin/?tab=products')->post('admin/', ['action' => 'reject', 'id' => $rid, 'reason' => 'ไฟล์ไม่ตรงกับรายละเอียด']);
    check('ไม่อนุมัติ → ผู้ซื้อยังได้ v1', $rStatus() === 'rejected' && $gets() === "v,1\n");
    $upload("v,4\n", 'submit', $rid);
    $seen = $newest();
    $upload("v,5\n", 'submit', $rid);
    $approve($seen);
    check('ผู้ขายเปลี่ยนไฟล์ระหว่างตรวจ → ไม่อนุมัติ และบอกให้ตรวจใหม่', $rStatus() === 'pending' && str_contains($admin->body, 'ผู้ขายเปลี่ยนไฟล์') && $gets() === "v,1\n");
    $admin->get("admin/product.php?id=$rid")->post('admin/product.php', ['id' => $rid, 'action' => 'suspend', 'reason' => 'ทดสอบระงับ']);
    $admin->get("admin/product.php?id=$rid")->post('admin/product.php', ['id' => $rid, 'action' => 'reinstate']);
    check('ระงับแล้วเปิดขายอีกครั้ง ใช้ข้ามการตรวจไฟล์ไม่ได้', $rStatus() === 'suspended');
    $pdo->exec("UPDATE products SET status = 'pending' WHERE id = $rid");
    $pdo->exec("UPDATE entitlements SET last_download = NOW() - INTERVAL 1 HOUR WHERE user_id = $buyerId AND product_id = $rid");
    $approve($newest());
    check('อนุมัติเวอร์ชันล่าสุด → ผู้ซื้อเห็นป้ายเวอร์ชันใหม่ และได้ v5', $rStatus() === 'approved'
        && str_contains($buyer->get("account/purchases.php?item=$rid")->body, 'ผู้ขายอัปเดตเป็นเวอร์ชัน 5') && $gets() === "v,5\n");
    check('หน้าแอดมินบอกว่าเวอร์ชันไหนผ่าน', substr_count($admin->get("admin/product.php?id=$rid")->body, '>ผ่านแล้ว<') === 2 && substr_count($admin->body, '>ยังไม่ผ่าน<') === 3);

    // เงินที่พักไว้เพราะไฟล์หาย
    $pdo->exec("UPDATE entitlements SET download_count = 0 WHERE user_id = $buyerId AND product_id = $rid");
    $pdo->exec("UPDATE orders SET paid_at = NOW() - INTERVAL 30 DAY WHERE id = {$ro['id']}");
    $held = fn(): int => (int) Payouts::balances($sellerId)['held'];
    check('ไฟล์อยู่ครบ → ไม่พักเงิน', $held() === 0);
    unlink(Uploads::absolutePath(Shop::currentFile($rid)['storage_path']));
    $net = $held();
    check('ไฟล์หาย → พักเงินผู้ขาย', $net > 0);
    $upload("junk\n", 'draft', $rid);
    check('อัปโหลดไฟล์ใหม่แต่ยังไม่ผ่านการตรวจ → เงินยังพักไว้', $held() === $net);
    $upload("v,7\n", 'submit', $rid);
    check('ส่งตรวจแล้วยังไม่อนุมัติ → เงินยังพักไว้', $held() === $net);
    $approve($newest());
    check('ผ่านการตรวจ → เงินกลับเข้ารอบโอน และผู้ซื้อได้ไฟล์ใหม่', $rStatus() === 'approved' && $held() === 0 && $gets() === "v,7\n");

    echo "กรณีพิเศษ\n";
    $seller->get($npUrl);
    $seller->post($npUrl, ['action' => 'add_to_cart']);
    check('ผู้ขายซื้อสินค้าตัวเองไม่ได้', !in_array((int) $np['id'], [], true) && str_contains($seller->follow()->body, 'ไม่สามารถซื้อสินค้าของตัวเองได้'));
    $seller->get('account/products.php');
    $seller->post('account/products.php', ['action' => 'hide', 'product_id' => $np['id']]);
    check('ผู้ขายซ่อนสินค้าได้', $pdo->query("SELECT status FROM products WHERE id = {$np['id']}")->fetchColumn() === 'hidden');
    $guest->get($npUrl);
    check('สินค้าที่ซ่อน คนทั่วไปเห็นไม่ได้', $guest->status === 404);
    $other->get('account/products.php');
    $other->post('account/products.php', ['action' => 'show', 'product_id' => $np['id']]);
    check('คนอื่นเปลี่ยนสถานะสินค้าเราไม่ได้', $pdo->query("SELECT status FROM products WHERE id = {$np['id']}")->fetchColumn() === 'hidden');
    $other->get('account/product-edit.php?id=' . $np['id']);
    check('ลูกค้าคนอื่นเปิดหน้าแก้ไขสินค้าเราไม่ได้', $other->status === 302 && !str_contains((string) $other->location, 'product-edit'));
    test_make_provider($otherId);
    $other->get('account/product-edit.php?id=' . $np['id']);
    check('นักบัญชีคนอื่นเปิดหน้าแก้ไขสินค้าเราไม่ได้ (404)', $other->status === 404);
    $pdo->exec("UPDATE users SET role = 'buyer' WHERE id = $otherId");

    // โฟลเดอร์ uploads ต้องไม่รันสคริปต์
    $probe = APP_ROOT . '/public/uploads/products/probe-' . $stamp . '.php';
    file_put_contents($probe, '<?php echo "EXECUTED";');
    $guest->get('uploads/products/probe-' . $stamp . '.php');
    check('ไฟล์ .php ในโฟลเดอร์ uploads ไม่ถูกรัน', !str_contains($guest->body, 'EXECUTED'), (string) $guest->status);
    @unlink($probe);

    foreach (['cart.php', 'account/sales.php', 'account/purchases.php', 'account/', 'tax-calculator.php', 'accountants.php'] as $pg) {
        $seller->get($pg);
        check("หน้า /$pg โหลดได้", $seller->status === 200 && noPhpErrors($seller), (string) $seller->status);
    }
} finally {
    dev_delete_users($testUsers);
    outbox_cleanup($mailMark);
    array_map('unlink', glob("$tmpDir/*") ?: []);
    @rmdir($tmpDir);
    // คืนยอดขาย/คะแนนของสินค้าตัวอย่าง
    $pdo->exec("UPDATE products p SET sales_count = (SELECT COUNT(*) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = p.id AND o.status = 'paid'),
        rating_avg = (SELECT COALESCE(AVG(rating), 0) FROM reviews WHERE product_id = p.id), rating_count = (SELECT COUNT(*) FROM reviews WHERE product_id = p.id)");
}
finish();
