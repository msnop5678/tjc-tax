<?php
// ข้อมูลตัวอย่างสำหรับเครื่อง dev เท่านั้น: php tools/dev/seed-demo.php
// ลบทิ้ง: php tools/dev/seed-demo.php --remove
// บัญชีตัวอย่างทั้งหมดใช้อีเมล @example.com รหัสผ่าน demo1234
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

require __DIR__ . '/lib-cleanup.php';
$pdo = Database::pdo();

if (in_array('--remove', $argv, true)) {
    $ids = $pdo->query("SELECT id FROM users WHERE email LIKE 'demo%@example.com'")->fetchAll(PDO::FETCH_COLUMN);
    $n = dev_delete_users($ids);
    echo "ลบผู้ใช้ตัวอย่าง $n บัญชี พร้อมโปรไฟล์ สินค้า คำสั่งซื้อ รีวิว คำขอติดต่อ และไฟล์\n";
    exit;
}

$serviceIds = array_column(Accountants::services(), 'id', 'name');
$offices = [
    ['สำนักงานบัญชี ดีเอ็น แอคเคาน์ติ้ง', 'กรุงเทพมหานคร', 'เขตบางกะปิ', 'premium', 1, '12345', '', ['รับทำบัญชีรายเดือน' => 2500, 'ภาษีมูลค่าเพิ่ม (ภ.พ.30)' => null, 'ปิดงบการเงิน' => 15000, 'ตรวจสอบบัญชี (CPA)' => 12000]],
    ['Smart Tax & Accounting', 'กรุงเทพมหานคร', 'เขตจตุจักร', 'pro', 1, '', 'TA-6601', ['ยื่นภาษีเงินได้บุคคลธรรมดา' => 1500, 'วางแผนภาษี' => 3000, 'ที่ปรึกษาบัญชีและภาษี' => null]],
    ['เชียงใหม่การบัญชี', 'เชียงใหม่', 'อำเภอเมืองเชียงใหม่', 'free', 1, '', '', ['รับทำบัญชีรายเดือน' => 1800, 'จดทะเบียนบริษัท / ห้างหุ้นส่วน' => 5000, 'ประกันสังคม / เงินเดือน' => 500]],
    ['ขอนแก่น แอคเคาท์ เซอร์วิส', 'ขอนแก่น', 'อำเภอเมืองขอนแก่น', 'free', 0, '', '', ['รับทำบัญชีรายเดือน' => 1500, 'ยื่นภาษีเงินได้บุคคลธรรมดา' => 800]],
    ['ภูเก็ต บิสซิเนส คอนซัลท์', 'ภูเก็ต', 'อำเภอกะทู้', 'pro', 1, '9876', '', ['ตรวจสอบบัญชี (CPA)' => 15000, 'ปิดงบการเงิน' => 12000, 'ยื่นภาษีนิติบุคคล (ภ.ง.ด.50/51)' => null]],
    ['ชลบุรี ทีม แอคเคาน์ติ้ง', 'ชลบุรี', 'อำเภอศรีราชา', 'free', 0, '', '', ['รับทำบัญชีรายเดือน' => 2000, 'ภาษีหัก ณ ที่จ่าย' => null, 'ประกันสังคม / เงินเดือน' => 600]],
];

$created = 0;
foreach ($offices as $i => [$name, $province, $district, $plan, $verified, $cpa, $ta, $svc]) {
    $email = 'demo' . ($i + 1) . '@example.com';
    if (Auth::emailExists($email)) continue;
    $uid = Auth::register($email, 'demo1234', $name, 'accountant');
    $services = [];
    foreach ($svc as $sname => $price) {
        if (isset($serviceIds[$sname])) $services[(int) $serviceIds[$sname]] = $price;
    }
    $p = Accountants::save($uid, [
        'office_name' => $name, 'province' => $province, 'district' => $district,
        'address' => "123/4 ถนนตัวอย่าง $district $province", 'phone' => '02-000-000' . $i, 'line_id' => '@demo' . ($i + 1),
        'license_cpa' => $cpa, 'license_ta' => $ta,
        'description' => "ข้อมูลตัวอย่างสำหรับทดสอบระบบ\nให้บริการด้านบัญชีและภาษีครบวงจรในพื้นที่$province",
    ], $services);
    $pdo->prepare('UPDATE accountant_profiles SET plan = ?, is_verified = ? WHERE id = ?')->execute([$plan, $verified, $p['id']]);
    $created++;
}

// รีวิวตัวอย่าง: demo2 รีวิว demo1, demo1 รีวิว demo3
$rev = [[2, 1, 5, 'บริการดี ตอบเร็ว ปิดงบทันเวลา'], [1, 3, 4, 'ราคาเหมาะสม']];
foreach ($rev as [$from, $to, $rating, $comment]) {
    $uid = $pdo->query("SELECT id FROM users WHERE email = 'demo$from@example.com'")->fetchColumn();
    $acc = Accountants::findByUser((int) $pdo->query("SELECT id FROM users WHERE email = 'demo$to@example.com'")->fetchColumn());
    if ($uid && $acc && !Accountants::hasReviewed((int) $uid, (int) $acc['id'])) {
        Accountants::addReview((int) $uid, (int) $acc['id'], $rating, $comment);
    }
}

echo "สร้างสำนักงานตัวอย่าง $created แห่ง\n";

// ข้อมูลผู้ให้บริการตัวอย่าง (รูปแบบงาน + ตำแหน่ง) — เลขบัตรสมมติที่ผ่าน checksum
$posIds = array_column(Providers::positions(), 'id', 'name');
$demoProviders = [
    // [demo#, ชื่อ, นามสกุล, รูปแบบงาน, ตำแหน่ง]
    1 => ['สมชาย', 'บัญชีดี', 'both', ['ผู้ทำบัญชี (บันทึกบัญชี / ปิดงบ)', 'ผู้สอบบัญชีรับอนุญาต (CPA)', 'หัวหน้าบัญชี / ผู้จัดการบัญชี']],
    2 => ['สุดา', 'ภาษีเก่ง', 'freelance', ['ภาษีอากร (ภ.พ.30, ภ.ง.ด.1/3/53)', 'ที่ปรึกษาภาษี / วางแผนภาษี', 'ผู้สอบบัญชีภาษีอากร (TA)']],
    3 => ['วิชัย', 'ล้านนา', 'freelance', ['พนักงานบัญชีทั่วไป', 'เงินเดือน / ประกันสังคม', 'จดทะเบียนบริษัท / ห้างหุ้นส่วน']],
    4 => ['มาลี', 'อีสานดี', 'fulltime', ['พนักงานบัญชีทั่วไป', 'บัญชีลูกหนี้ / เจ้าหนี้']],
    5 => ['ธนา', 'อันดามัน', 'both', ['ผู้สอบบัญชีรับอนุญาต (CPA)', 'ผู้ตรวจสอบภายใน', 'บัญชีต้นทุน']],
    6 => ['ปรียา', 'ตะวันออก', 'fulltime', ['เงินเดือน / ประกันสังคม', 'ภาษีอากร (ภ.พ.30, ภ.ง.ด.1/3/53)', 'วางระบบบัญชี / โปรแกรมบัญชี (Express, ERP)']],
];
$pv = 0;
foreach ($demoProviders as $no => [$first, $last, $work, $posNames]) {
    $uid = (int) $pdo->query("SELECT id FROM users WHERE email = 'demo$no@example.com'")->fetchColumn();
    if (!$uid || Providers::exists($uid)) continue;
    $office = Accountants::findByUser($uid);
    $st = $pdo->prepare('SELECT * FROM th_addresses WHERE province = ? ORDER BY id LIMIT 1');
    $st->execute([$office['province'] ?? 'กรุงเทพมหานคร']);
    $addr = $st->fetch();
    if (!$addr) { echo "ข้ามข้อมูลผู้ให้บริการ: ยังไม่ได้นำเข้าที่อยู่ (php tools/setup/import-th-address.php)\n"; break; }
    $id12 = '199990000' . str_pad((string) $no, 3, '0', STR_PAD_LEFT);
    $sum = 0;
    for ($k = 0; $k < 12; $k++) $sum += (int) $id12[$k] * (13 - $k);
    Providers::save($uid, [
        'title' => in_array($no, [2, 4, 6], true) ? 'นางสาว' : 'นาย', 'first_name' => $first, 'last_name' => $last,
        'national_id' => $id12 . ((11 - $sum % 11) % 10), 'address_line' => "$no/1 หมู่ 1 ถนนตัวอย่าง",
        'subdistrict' => $addr['subdistrict'], 'district' => $addr['district'], 'province' => $addr['province'], 'postcode' => $addr['postcode'],
        'work_type' => $work,
    ], array_values(array_filter(array_map(fn($n) => (int) ($posIds[$n] ?? 0), $posNames))));
    $pv++;
}
echo "สร้างข้อมูลผู้ให้บริการตัวอย่าง $pv คน\n";

// ---------------- สินค้าตัวอย่างในร้านไฟล์ ----------------
$catIds = array_column(Shop::categories(), 'id', 'slug');
$products = [
    // [seller demo#, หมวด, ชื่อ, ราคาบาท, หัวคอลัมน์]
    [1, 'payroll', 'ไฟล์ Excel คำนวณเงินเดือน ประกันสังคม และภาษีหัก ณ ที่จ่าย (ภ.ง.ด.1)', 299,
        ['รหัส', 'ชื่อพนักงาน', 'เงินเดือน', 'ประกันสังคม', 'ภาษีหัก ณ ที่จ่าย', 'รับสุทธิ']],
    [1, 'vat', 'รายงานภาษีซื้อ-ภาษีขาย และสรุป ภ.พ.30 รายเดือน', 199,
        ['วันที่', 'เลขที่ใบกำกับ', 'ชื่อผู้ซื้อ/ผู้ขาย', 'เลขผู้เสียภาษี', 'มูลค่า', 'VAT']],
    [5, 'fixed-assets', 'ทะเบียนทรัพย์สินและคำนวณค่าเสื่อมราคาอัตโนมัติ (วิธีเส้นตรง)', 249,
        ['รหัสทรัพย์สิน', 'รายการ', 'วันที่ซื้อ', 'ราคาทุน', 'อายุ (ปี)', 'ค่าเสื่อมสะสม']],
    [2, 'budget-cashflow', 'Template ประมาณการกระแสเงินสด 12 เดือน สำหรับ SME', 349,
        ['รายการ', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'รวม']],
    [2, 'personal-tax-planning', 'ไฟล์วางแผนภาษีเงินได้บุคคลธรรมดา + ค่าลดหย่อนครบทุกรายการ', 0,
        ['รายการ', 'จำนวนเงิน', 'เพดาน', 'ใช้สิทธิ์ได้', 'หมายเหตุ', '']],
    [6, 'withholding-tax', 'ทะเบียนคุม 50 ทวิ และสรุป ภ.ง.ด.3 / ภ.ง.ด.53', 149,
        ['วันที่จ่าย', 'ผู้รับเงิน', 'ประเภทเงินได้', 'จำนวนเงิน', 'อัตรา', 'ภาษีที่หัก']],
];

function demo_preview_png(string $title, array $cols): string
{
    $w = 1200; $h = 750;
    $im = imagecreatetruecolor($w, $h);
    $white = imagecolorallocate($im, 255, 255, 255);
    $green = imagecolorallocate($im, 16, 124, 65);
    $head = imagecolorallocate($im, 230, 242, 239);
    $line = imagecolorallocate($im, 210, 216, 222);
    $ink = imagecolorallocate($im, 28, 36, 48);
    $mute = imagecolorallocate($im, 107, 118, 134);
    $font = 'C:/Windows/Fonts/tahoma.ttf';
    imagefill($im, 0, 0, $white);
    imagefilledrectangle($im, 0, 0, $w, 70, $green);
    imagettftext($im, 22, 0, 30, 46, $white, $font, mb_strimwidth($title, 0, 70, '…'));
    $colW = (int) (($w - 60) / count($cols));
    $y0 = 110; $rowH = 44;
    imagefilledrectangle($im, 30, $y0, $w - 30, $y0 + $rowH, $head);
    foreach ($cols as $i => $c) imagettftext($im, 15, 0, 42 + $i * $colW, $y0 + 29, $ink, $font, $c);
    mt_srand(crc32($title));
    for ($r = 1; $r <= 12; $r++) {
        $y = $y0 + $r * $rowH;
        foreach ($cols as $i => $c) {
            $txt = $i === 0 ? (string) $r : ($i >= 2 ? number_format(mt_rand(1000, 90000)) . '.00' : 'ตัวอย่าง ' . $r);
            imagettftext($im, 14, 0, 42 + $i * $colW, $y + 29, $i === 0 ? $mute : $ink, $font, $txt);
        }
    }
    for ($r = 0; $r <= 13; $r++) imageline($im, 30, $y0 + $r * $rowH, $w - 30, $y0 + $r * $rowH, $line);
    for ($i = 0; $i <= count($cols); $i++) imageline($im, 30 + $i * $colW, $y0, 30 + $i * $colW, $y0 + 13 * $rowH, $line);
    imagettftext($im, 13, 0, 30, $h - 20, $mute, $font, 'ภาพตัวอย่าง (ข้อมูลสมมติ)');
    $tmp = tempnam(sys_get_temp_dir(), 'img') . '.png';
    imagepng($im, $tmp);
    return $tmp;
}

$made = 0;
foreach ($products as [$sellerNo, $catSlug, $title, $price, $cols]) {
    $sellerId = (int) $pdo->query("SELECT id FROM users WHERE email = 'demo$sellerNo@example.com'")->fetchColumn();
    if (!$sellerId) continue;
    $exists = $pdo->prepare('SELECT 1 FROM products WHERE seller_id = ? AND title = ?');
    $exists->execute([$sellerId, $title]);
    if ($exists->fetchColumn()) continue;

    if (!Shop::sellerAccount($sellerId)) {
        Shop::saveSellerAccount($sellerId, ['legal_name' => "ผู้ขายตัวอย่าง $sellerNo", 'tax_id' => '1234567890121', 'bank_code' => 'KBANK', 'bank_account' => '0001112223',
            'address' => "$sellerNo/1 ถนนตัวอย่าง แขวงตัวอย่าง เขตตัวอย่าง กรุงเทพมหานคร 10100"]);
    }

    // ไฟล์จริงที่ขาย: CSV (UTF-8 BOM เปิดใน Excel ภาษาไทยได้)
    $csv = tempnam(sys_get_temp_dir(), 'csv');
    $fh = fopen($csv, 'w');
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, $cols, ',', '"', '');
    for ($r = 1; $r <= 20; $r++) fputcsv($fh, array_map(fn($i) => $i === 0 ? $r : "ตัวอย่าง $r", array_keys($cols)), ',', '"', '');
    fclose($fh);
    [$file, $err] = Uploads::storeProductFile(['name' => "demo-$catSlug.csv", 'tmp_name' => $csv, 'size' => filesize($csv), 'error' => UPLOAD_ERR_OK]);
    @unlink($csv);
    if ($err) { echo "ข้าม $title: $err\n"; continue; }

    $png = demo_preview_png($title, $cols);
    [$img, $imgErr] = Uploads::storeImage(['name' => 'preview.png', 'tmp_name' => $png, 'size' => filesize($png), 'error' => UPLOAD_ERR_OK]);
    @unlink($png);

    $pid = Shop::saveProduct($sellerId, [
        'title' => $title, 'category_id' => (int) $catIds[$catSlug], 'price_satang' => $price * 100, 'license_type' => 'single_business',
        'description' => "ข้อมูลตัวอย่างสำหรับทดสอบระบบ\n\nสิ่งที่ได้รับ:\n• ไฟล์พร้อมใช้ " . implode(', ', array_filter($cols)) . "\n• คำอธิบายวิธีใช้งานในไฟล์\n\nเหมาะสำหรับ: กิจการขนาดเล็กและสำนักงานบัญชี",
    ], null, $file, $img ? [$img] : [], [], true);
    Shop::approve($pid);
    $made++;
}
echo "สร้างสินค้าตัวอย่าง $made รายการ\n";
