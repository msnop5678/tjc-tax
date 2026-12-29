<?php
// ทดสอบระบบโอนรายได้ผู้ขาย: ระยะคุ้มครอง, รอบโอน, กันจ่ายซ้ำ, ภาษีหัก ณ ที่จ่าย, 50 ทวิ, รายงาน ภ.ง.ด., คืนเงิน
// รัน: php tests/payments/payout-e2e.php  (ต้องเปิด Apache + MySQL)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$testUsers = [];
$mark = outbox_mark();
$cfg = $GLOBALS['config']['payout'];
$GLOBALS['config']['mail']['driver'] = 'log';

function register_user(Client $c, string $email, string $name): int
{
    global $pdo, $testUsers;
    $c->get('register.php');
    test_register($c, ['display_name' => $name, 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    return $id;
}
function make_product(int $sellerId, int $priceBaht): array
{
    global $pdo, $stamp;
    static $n = 0;
    $n++;
    $pdo->prepare("INSERT INTO products (seller_id, category_id, title, slug, description, price_satang, status) VALUES (?, 1, ?, ?, 'ทดสอบระบบโอนรายได้', ?, 'approved')")
        ->execute([$sellerId, "ไฟล์ทดสอบโอนเงิน $n", "payout-test-$stamp-$n", $priceBaht * 100]);
    return ['id' => (int) $pdo->lastInsertId(), 'seller_id' => $sellerId, 'price_satang' => $priceBaht * 100];
}
/** ซื้อสินค้า (ชำระแล้ว ดาวน์โหลดแล้ว) แล้วย้อนเวลาชำระไป $daysAgo วัน */
function buy(int $buyerId, array $product, int $daysAgo): array
{
    global $pdo;
    $o = Shop::createOrder($buyerId, [$product], ['name' => '', 'tax_id' => '', 'address' => '']);
    Shop::markPaid((int) $o['id'], 'mock', 'payout-test-' . $o['id'], 'mock', null);
    $pdo->prepare('UPDATE orders SET paid_at = NOW() - INTERVAL ? DAY WHERE id = ?')->execute([$daysAgo, $o['id']]);
    $pdo->prepare('UPDATE entitlements SET download_count = 1 WHERE user_id = ? AND product_id = ?')->execute([$buyerId, $product['id']]);   // สินค้าทดสอบไม่มีไฟล์จริง
    return Shop::order((int) $o['id']);
}
$flash = fn(Client $c) => preg_match('/class="alert alert-(\w+)"[^>]*>(.*?)<\/div>/s', $c->body, $m) ? $m[1] . ': ' . strip_tags($m[2]) : '';
$byId = fn(array $groups, int $sid) => current(array_filter($groups, fn($g) => $g['seller_id'] === $sid)) ?: null;

try {
    echo "คำนวณพื้นฐาน\n";
    check('ตัวอักษร: 48.00', Payouts::bahtText(4800) === 'สี่สิบแปดบาทถ้วน', Payouts::bahtText(4800));
    check('ตัวอักษร: 1,221.50', Payouts::bahtText(122150) === 'หนึ่งพันสองร้อยยี่สิบเอ็ดบาทห้าสิบสตางค์', Payouts::bahtText(122150));
    check('ตัวอักษร: 2,011,001.01', Payouts::bahtText(201100101) === 'สองล้านหนึ่งหมื่นหนึ่งพันเอ็ดบาทหนึ่งสตางค์', Payouts::bahtText(201100101));
    check('ตัวอักษร: 0.25 / 0', Payouts::bahtText(25) === 'ยี่สิบห้าสตางค์' && Payouts::bahtText(0) === 'ศูนย์บาทถ้วน');
    $min = (int) round($cfg['wht_min_baht'] * 100);
    check('ภาษีหัก ณ ที่จ่าย: ต่ำกว่าเกณฑ์ไม่หัก', Payouts::wht($min - 1) === [0.0, 0]);
    check('ภาษีหัก ณ ที่จ่าย: ถึงเกณฑ์หักตามอัตรา', Payouts::wht(160000) === [(float) $cfg['wht_rate'], (int) round(160000 * $cfg['wht_rate'] / 100)]);
    check('CSV กันสูตร (CSV injection) + มี BOM', str_starts_with(Payouts::csv([['=HYPERLINK("x")', '-5', '+66']]), "\xEF\xBB\xBF\"'=HYPERLINK"));

    echo "เตรียมผู้ขาย\n";
    $sA = new Client(); $a = register_user($sA, "pa$stamp@example.com", 'ผู้ขาย A');
    $sB = new Client(); $b = register_user($sB, "pb$stamp@example.com", 'ผู้ขาย B');
    $sC = new Client(); $c = register_user($sC, "pc$stamp@example.com", 'ผู้ขาย C');
    $sD = new Client(); $d = register_user($sD, "pd$stamp@example.com", 'ผู้ขาย D');
    $bu = new Client(); $buyer = register_user($bu, "pbuy$stamp@example.com", 'ผู้ซื้อ');
    $ad = new Client(); $admin = register_user($ad, "padm$stamp@example.com", 'แอดมินทดสอบ');
    $pdo->exec("UPDATE users SET role = 'admin' WHERE id = $admin");
    // ลงขายได้เฉพาะนักบัญชี (ปกติได้ role นี้ตอนสร้างโปรไฟล์สำนักงาน)
    foreach ([$a, $b, $c, $d] as $pvId) test_make_provider($pvId);

    $form = ['legal_name' => 'นาย เอ ทดสอบ', 'entity_type' => 'individual', 'tax_id' => '1-2345-67890-12-1', 'address' => '',
             'bank_code' => 'KBANK', 'bank_account' => '123-4-56789-0', 'agree' => 1];
    $sA->get('account/seller.php');
    $sA->post('account/seller.php', $form);
    check('ไม่กรอกที่อยู่ → ฟอร์มแจ้งเตือน', $sA->status === 200 && str_contains($sA->body, 'กรุณากรอกที่อยู่'));
    $sA->post('account/seller.php', ['address' => '99/1 ถนนสุขุมวิท แขวงคลองเตย เขตคลองเตย กรุงเทพมหานคร 10110'] + $form);
    $acc = Shop::sellerAccount($a);
    check('บันทึกที่อยู่และประเภทผู้ขาย', $sA->status === 302 && $acc && str_contains((string) $acc['address'], 'คลองเตย') && $acc['entity_type'] === 'individual' && $acc['bank_account'] === '1234567890');

    $ad->get('admin/?tab=sellers');
    $ad->post('admin/', ['action' => 'verify_seller', 'id' => $a, 'tab' => 'sellers']);
    check('แอดมินยืนยันบัญชีผู้ขาย', (int) Shop::sellerAccount($a)['verified'] === 1);
    $sA->get('account/seller.php');
    $sA->post('account/seller.php', ['bank_account' => '9999999999', 'address' => '99/1 ถนนสุขุมวิท แขวงคลองเตย เขตคลองเตย กรุงเทพมหานคร 10110'] + $form);
    check('เปลี่ยนเลขบัญชี → ต้องยืนยันใหม่', (int) Shop::sellerAccount($a)['verified'] === 0);
    $sA->get('account/seller.php');
    $sA->post('account/seller.php', ['address' => '99/1 ถนนสุขุมวิท แขวงคลองเตย เขตคลองเตย กรุงเทพมหานคร 10110'] + $form);
    $pdo->exec("UPDATE seller_accounts SET verified = 1 WHERE user_id = $a");

    $addr = 'เลขที่ 1 ถนนทดสอบ แขวงทดสอบ เขตทดสอบ กรุงเทพมหานคร 10100';
    Shop::saveSellerAccount($b, ['legal_name' => 'บริษัท บี ทดสอบ จำกัด', 'entity_type' => 'company', 'tax_id' => '1234567890121', 'address' => $addr, 'bank_code' => 'SCB', 'bank_account' => '2222222222']);
    Shop::saveSellerAccount($c, ['legal_name' => 'ซี ยังไม่ยืนยัน', 'tax_id' => '1234567890121', 'address' => $addr, 'bank_code' => 'BBL', 'bank_account' => '3333333333']);
    Shop::saveSellerAccount($d, ['legal_name' => 'ดี ยอดน้อย', 'tax_id' => '1234567890121', 'address' => $addr, 'bank_code' => 'KTB', 'bank_account' => '4444444444']);
    $pdo->exec("UPDATE seller_accounts SET verified = 1 WHERE user_id IN ($b, $d)");

    // A: 2 รายการพ้นระยะ (1,000 บาท → สุทธิ 800 ×2 = 1,600 ≥ 1,000 หักภาษี) + 1 รายการยังอยู่ในระยะคุ้มครอง
    $pA1 = make_product($a, 1000); $pA2 = make_product($a, 1000); $pA3 = make_product($a, 1000);
    $oA1 = buy($buyer, $pA1, 20); $oA2 = buy($buyer, $pA2, 16); $oA3 = buy($buyer, $pA3, 2);
    $oB = buy($buyer, make_product($b, 500), 30);    // สุทธิ 400 ไม่ถึงเกณฑ์หักภาษี
    $oC = buy($buyer, make_product($c, 500), 30);    // บัญชียังไม่ยืนยัน
    $oD = buy($buyer, make_product($d, 100), 30);    // สุทธิ 80 ต่ำกว่าขั้นต่ำ
    buy($buyer, make_product($a, 0), 30);            // ของฟรี ไม่มีรายได้

    echo "ยอดรอโอน\n";
    $groups = Payouts::eligible();
    $gA = $byId($groups, $a); $gB = $byId($groups, $b); $gC = $byId($groups, $c); $gD = $byId($groups, $d);
    [, $whtA] = Payouts::wht(160000);
    check('A: 2 รายการพ้นระยะ (ไม่รวมรายการใหม่และของฟรี)', $gA && $gA['item_count'] === 2 && $gA['gross'] === 160000, json_encode($gA ? [$gA['item_count'], $gA['gross']] : null));
    check('A: หักภาษี ณ ที่จ่าย', $gA && $gA['wht'] === $whtA && $gA['net'] === 160000 - $whtA && !$gA['issues']);
    check('B: ต่ำกว่าเกณฑ์ ไม่หักภาษี', $gB && $gB['wht'] === 0 && $gB['net'] === 40000 && !$gB['issues']);
    check('C: บัญชียังไม่ยืนยัน → ยังโอนไม่ได้', $gC && $gC['issues'] === ['unverified']);
    check('D: ยอดต่ำกว่าขั้นต่ำ → ยกไปรอบหน้า', $gD && $gD['issues'] === ['below_min']);
    $bal = Payouts::balances($a);
    check('ยอดผู้ขาย: ระยะคุ้มครอง 800 / พร้อมโอน 1,600', $bal['hold'] === 80000 && $bal['available'] === 160000 && $bal['next_release'] !== null, json_encode($bal));

    $got = fn(int $n) => $pdo->exec("UPDATE entitlements SET download_count = $n WHERE user_id = $buyer AND product_id = {$pA1['id']}");
    $got(0);
    $bal = Payouts::balances($a);
    check('ไฟล์หายและลูกค้ายังไม่เคยโหลด → ไม่เข้ารอบโอน', $byId(Payouts::eligible(), $a)['item_ids'] === [(int) $pdo->query("SELECT id FROM order_items WHERE order_id = {$oA2['id']}")->fetchColumn()]);
    check('ยอดที่พักไว้ยังนับเป็นเงินค้างโอน', $bal['held'] === 80000 && $bal['available'] === 80000 && $bal['hold'] === 160000, json_encode($bal));
    check('ผู้ขายคนอื่นไม่ถูกพักเงินไปด้วย', Payouts::balances($b)['held'] === 0 && Payouts::balances($b)['available'] === 40000);
    $sA->get('account/payouts.php');
    $ad->get('admin/payouts.php');
    check('ผู้ขายและแอดมินเห็นว่าพักเงินไว้', str_contains($sA->body, 'พักไว้ ฿800.00') && str_contains($ad->body, 'พักไว้ ') && noPhpErrors($sA) && noPhpErrors($ad));
    $got(1);

    $sA->get('account/payouts.php');
    check('หน้าการโอนรายได้ของผู้ขาย', $sA->status === 200 && noPhpErrors($sA) && str_contains($sA->body, '1,600.00') && str_contains($sA->body, '800.00'));
    $sA->get('admin/payouts.php');
    check('ผู้ขายเข้าหน้าแอดมินไม่ได้', $sA->status === 404);
    $ad->get('admin/payouts.php');
    check('หน้าแอดมิน: แสดงยอดรอโอนและปัญหาของแต่ละราย', $ad->status === 200 && noPhpErrors($ad) && str_contains($ad->body, 'ผู้ขาย A')
        && str_contains($ad->body, 'แอดมินยังไม่ยืนยันบัญชี') && str_contains($ad->body, 'ยอดยังไม่ถึงขั้นต่ำ'));

    // ห้ามสร้างรอบที่ดึงยอดของผู้ขายจริงที่ไม่ใช่ข้อมูลทดสอบ
    $others = array_filter($groups, fn($g) => !$g['issues'] && !in_array($g['seller_id'], $testUsers, true));
    if ($others) throw new RuntimeException('มียอดรอโอนของผู้ขายอื่นในฐานข้อมูล — ข้ามการทดสอบรอบโอนเพื่อไม่ให้กระทบข้อมูลจริง');

    echo "สร้างรอบโอน\n";
    $ad->post('admin/payouts.php', ['action' => 'create_batch', 'note' => 'รอบทดสอบ']);
    $batchId = preg_match('/batch=(\d+)/', (string) $ad->location, $m) ? (int) $m[1] : 0;
    $payouts = $batchId ? Payouts::batchPayouts($batchId) : [];
    $poA = $byId(array_map(fn($p) => $p + ['seller_id' => (int) $p['seller_id']], $payouts), $a);
    $poB = $byId(array_map(fn($p) => $p + ['seller_id' => (int) $p['seller_id']], $payouts), $b);
    check('สร้างรอบ: เฉพาะผู้ขายที่พร้อม (A, B)', $batchId > 0 && count($payouts) === 2 && $poA && $poB);
    check('เก็บข้อมูลบัญชี ณ เวลาสร้างรอบ', $poA && $poA['legal_name'] === 'นาย เอ ทดสอบ' && $poA['bank_account'] === '1234567890' && (int) $poA['wht_satang'] === $whtA && (int) $poA['item_count'] === 2);
    check('B เป็นนิติบุคคล', $poB && $poB['entity_type'] === 'company');
    $ad->follow();
    check('หน้ารอบโอน', $ad->status === 200 && noPhpErrors($ad) && str_contains($ad->body, 'ดาวน์โหลดไฟล์โอนเงิน'));

    $before = (int) $pdo->query('SELECT COUNT(*) FROM payout_items')->fetchColumn();
    $ad->get('admin/payouts.php');
    $ad->post('admin/payouts.php', ['action' => 'create_batch']);
    $ad->follow();
    check('สร้างรอบซ้ำ → ไม่มีรายการให้โอนซ้ำ', str_contains($flash($ad), 'ไม่มีผู้ขายที่พร้อมโอน') && (int) $pdo->query('SELECT COUNT(*) FROM payout_items')->fetchColumn() === $before);
    try {
        $pdo->prepare('INSERT INTO payout_items (payout_id, order_item_id) VALUES (?, (SELECT id FROM order_items WHERE order_id = ?))')->execute([$poB['id'], $oA1['id']]);
        $dup = false;
    } catch (PDOException) { $dup = true; }
    check('ฐานข้อมูลกันรายการขายเดียวอยู่ 2 การโอน', $dup);
    $bal = Payouts::balances($a);
    check('ยอดผู้ขาย: ย้ายไป "กำลังโอน"', $bal['available'] === 0 && $bal['processing'] === 160000 - $whtA);

    $ad->get("admin/payouts.php?batch=$batchId&export=bank");
    $csv = $ad->body;
    check('ไฟล์โอนเงิน CSV (UTF-8 BOM, บัญชี, ยอดสุทธิ, อ้างอิง)', str_starts_with($csv, "\xEF\xBB\xBF") && str_contains((string) $ad->header('Content-Type'), 'text/csv')
        && str_contains($csv, '1234567890') && str_contains($csv, number_format((160000 - $whtA) / 100, 2, '.', '')) && str_contains($csv, Payouts::ref($poA)) && substr_count($csv, "\n") === 3);

    echo "คืนเงิน\n";
    $ad->get('admin/?tab=orders');
    $ad->post('admin/', ['action' => 'order_refund', 'id' => $oA1['id'], 'tab' => 'orders']);
    $ad->follow();
    check('คืนเงินไม่ได้ถ้าอยู่ในรอบโอนแล้ว', str_contains($flash($ad), 'อยู่ในรอบโอน') && Shop::order((int) $oA1['id'])['status'] === 'paid');
    $sales = (int) $pdo->query("SELECT sales_count FROM products WHERE id = {$pA3['id']}")->fetchColumn();
    $ad->post('admin/', ['action' => 'order_refund', 'id' => $oA3['id'], 'tab' => 'orders']);
    check('คืนเงินรายการที่ยังไม่โอน → refunded, ยกเลิกสิทธิ์ดาวน์โหลด', Shop::order((int) $oA3['id'])['status'] === 'refunded' && !Shop::owns($buyer, $pA3['id'])
        && (int) $pdo->query("SELECT sales_count FROM products WHERE id = {$pA3['id']}")->fetchColumn() === $sales - 1);
    check('ยอดที่คืนเงินแล้วไม่นับเป็นรายได้ผู้ขาย', Payouts::balances($a)['hold'] === 0);
    $pdo->prepare("INSERT INTO payment_attempts (order_id, provider, charge_id, method, amount_satang, status) VALUES (?, 'omise', ?, 'promptpay', 100000, 'duplicate')")
        ->execute([$oA1['id'], "chrg_test_dup_$stamp"]);
    $attId = (int) $pdo->lastInsertId();
    $ad->get('admin/?tab=orders');
    check('แจ้งเตือนรายการจ่ายซ้ำ + ปุ่มคืนเงินแล้ว', str_contains($ad->body, "chrg_test_dup_$stamp") && str_contains($ad->body, 'attempt_refunded'));
    $ad->post('admin/', ['action' => 'attempt_refunded', 'id' => $attId, 'tab' => 'orders']);
    check('บันทึกคืนเงินรายการจ่ายซ้ำ → หายจากแจ้งเตือน', $pdo->query("SELECT status FROM payment_attempts WHERE id = $attId")->fetchColumn() === 'refunded');

    echo "บันทึกผลการโอน\n";
    $ad->get("admin/payouts.php?batch=$batchId");
    $ad->post("admin/payouts.php?batch=$batchId", ['action' => 'mark_paid', 'id' => $poA['id'], 'ref' => 'KB-REF-001', 'date' => date('Y-m-d')]);
    $pA = Payouts::find((int) $poA['id']);
    check('โอนแล้ว: ออกเลขที่ 50 ทวิ', $pA['status'] === 'paid' && preg_match('#^' . ((int) date('Y') + 543) . '/\d{6}$#', (string) $pA['wht_doc_no']) === 1 && $pA['transfer_ref'] === 'KB-REF-001', (string) $pA['wht_doc_no']);
    $mail = $pdo->query("SELECT * FROM email_outbox WHERE id > $mark AND to_email = " . $pdo->quote("pa$stamp@example.com") . " AND template = 'payout_paid'")->fetch();
    check('อีเมลแจ้งผู้ขาย (ยอดสุทธิ + ลิงก์ 50 ทวิ)', $mail && str_contains($mail['subject'], number_format((160000 - $whtA) / 100, 2)) && str_contains($mail['html'], 'wht-cert.php?id=' . $poA['id']));
    check('รอบยังไม่เสร็จ (B รอโอน)', Payouts::batch($batchId)['status'] === 'processing');
    $ad->get("admin/payouts.php?batch=$batchId");
    $ad->post("admin/payouts.php?batch=$batchId", ['action' => 'mark_paid', 'id' => $poA['id'], 'ref' => 'X', 'date' => date('Y-m-d')]);
    check('กดโอนแล้วซ้ำ → ไม่เปลี่ยนแปลง', Payouts::find((int) $poA['id'])['wht_doc_no'] === $pA['wht_doc_no'] && Payouts::find((int) $poA['id'])['transfer_ref'] === 'KB-REF-001');
    check('วันที่โอนในอนาคต → ไม่รับ', (function () use ($poB) { try { Payouts::markPaid((int) $poB['id'], '', date('Y-m-d', time() + 5 * 86400)); return false; } catch (InvalidArgumentException) { return true; } })());

    $ad->get("admin/payouts.php?batch=$batchId");
    $ad->post("admin/payouts.php?batch=$batchId", ['action' => 'mark_failed', 'id' => $poB['id'], 'reason' => '']);
    check('โอนไม่สำเร็จต้องระบุสาเหตุ', Payouts::find((int) $poB['id'])['status'] === 'pending');
    $ad->get("admin/payouts.php?batch=$batchId");
    $ad->post("admin/payouts.php?batch=$batchId", ['action' => 'mark_failed', 'id' => $poB['id'], 'reason' => 'เลขบัญชีไม่ถูกต้อง']);
    check('โอนไม่สำเร็จ → ยอดกลับเข้ากองรอโอน', Payouts::find((int) $poB['id'])['status'] === 'failed' && ($g = $byId(Payouts::eligible(), $b)) && $g['gross'] === 40000);
    check('อีเมลแจ้งโอนไม่สำเร็จ', (bool) $pdo->query("SELECT 1 FROM email_outbox WHERE id > $mark AND to_email = " . $pdo->quote("pb$stamp@example.com") . " AND template = 'payout_failed'")->fetchColumn());
    check('รอบเสร็จสิ้น', Payouts::batch($batchId)['status'] === 'completed');

    echo "หนังสือรับรอง 50 ทวิ และรายงาน\n";
    $sA->get('account/wht-cert.php?id=' . $poA['id']);
    check('ผู้ขายเปิด 50 ทวิ ของตัวเองได้', $sA->status === 200 && noPhpErrors($sA) && str_contains($sA->body, $pA['wht_doc_no'])
        && str_contains($sA->body, '1 2345 67890 12 1') && str_contains($sA->body, e(Payouts::bahtText($whtA))) && str_contains($sA->body, '☑ (4) ภ.ง.ด.3'));
    $sB->get('account/wht-cert.php?id=' . $poA['id']);
    check('ผู้ขายอื่นเปิดไม่ได้', $sB->status === 404);
    $sB->get('account/wht-cert.php?id=' . $poB['id']);
    check('การโอนที่ไม่สำเร็จไม่มี 50 ทวิ', $sB->status === 404);
    $ad->get('account/wht-cert.php?id=' . $poA['id']);
    check('แอดมินเปิดได้', $ad->status === 200);
    $sA->get('account/payouts.php');
    check('ประวัติการโอนของผู้ขาย', str_contains($sA->body, 'โอนแล้ว') && str_contains($sA->body, 'wht-cert.php?id=' . $poA['id']) && str_contains($sA->body, number_format((160000 - $whtA) / 100, 2)));
    $sB->get('account/payouts.php');
    check('ผู้ขายเห็นสาเหตุที่โอนไม่สำเร็จ', str_contains($sB->body, 'เลขบัญชีไม่ถูกต้อง'));

    $rep = Payouts::whtReport(date('Y-m'));
    check('รายงาน: A อยู่ใน ภ.ง.ด.3', in_array((int) $poA['id'], array_map('intval', array_column($rep['pnd3'], 'id')), true)
        && !in_array((int) $poA['id'], array_map('intval', array_column($rep['pnd53'], 'id')), true));
    $ad->get('admin/payouts.php?view=wht&month=' . date('Y-m'));
    check('หน้ารายงานภาษีหัก ณ ที่จ่าย', $ad->status === 200 && noPhpErrors($ad) && str_contains($ad->body, 'นาย เอ ทดสอบ'));
    $ad->get('admin/payouts.php?view=wht&month=' . date('Y-m') . '&export=pnd3');
    check('ดาวน์โหลด ภ.ง.ด.3 CSV', str_contains($ad->body, '1234567890121') && str_contains($ad->body, number_format($whtA / 100, 2, '.', '')) && str_contains($ad->body, $pA['wht_doc_no']));
    $ad->get('admin/payouts.php');
    check('หน้าแอดมินแสดงรอบที่ผ่านมา', str_contains($ad->body, "?batch=$batchId") && str_contains($ad->body, 'เสร็จสิ้น'));
} catch (Throwable $ex) {
    check('ไม่มี exception', false, $ex->getMessage() . ' @ ' . basename($ex->getFile()) . ':' . $ex->getLine());
} finally {
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
}
finish();
