<?php
// ข้อมูลตัวอย่างสำหรับเครื่อง dev เท่านั้น: php tools/dev/seed-demo.php
// ลบทิ้ง: php tools/dev/seed-demo.php --remove
// ใส่ไฟล์ที่ซื้อให้บัญชีของตัวเองด้วย: php tools/dev/seed-demo.php --buyer=อีเมล (--remove ลบคำสั่งซื้อเหล่านี้ด้วย)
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

$extraBuyer = null;
foreach ($argv as $a) if (str_starts_with($a, '--buyer=')) $extraBuyer = substr($a, 8);
if ($extraBuyer !== null && !Auth::emailExists($extraBuyer)) exit("ไม่พบบัญชีที่ใช้อีเมลนี้\n");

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
    [1, 'excel-accounting', 'สมุดรายวันทั่วไปและบัญชีแยกประเภท พร้อมงบทดลอง', 290,
        ['วันที่', 'เลขที่เอกสาร', 'ชื่อบัญชี', 'เดบิต', 'เครดิต', 'ยอดคงเหลือ']],
    [3, 'excel-accounting', 'ผังบัญชีมาตรฐานสำหรับธุรกิจซื้อมาขายไป', 0,
        ['รหัสบัญชี', 'ชื่อบัญชี', 'หมวด', 'ระดับ', 'ยอดยกมา']],
    [4, 'excel-accounting', 'ทะเบียนคุมลูกหนี้-เจ้าหนี้ และรายงานอายุหนี้', 259,
        ['เลขที่', 'ชื่อคู่ค้า', 'ยอดหนี้', 'เกิน 30 วัน', 'เกิน 60 วัน', 'เกิน 90 วัน']],
    [6, 'excel-accounting', 'กระทบยอดเงินฝากธนาคารรายเดือน', 129,
        ['วันที่', 'รายการ', 'ตามบัญชี', 'ตามธนาคาร', 'ผลต่าง']],
    [3, 'payroll', 'ตารางลงเวลาทำงานและคำนวณค่าล่วงเวลา (OT)', 179,
        ['รหัส', 'ชื่อพนักงาน', 'ชั่วโมงปกติ', 'OT 1.5 เท่า', 'OT 3 เท่า', 'รวมค่าล่วงเวลา']],
    [6, 'payroll', 'สลิปเงินเดือนพิมพ์ได้ทันที 50 คน', 99,
        ['รหัส', 'ชื่อพนักงาน', 'รายได้', 'รายการหัก', 'รับสุทธิ']],
    [4, 'payroll', 'แบบสรุปเงินสมทบประกันสังคมรายเดือน (สปส. 1-10)', 149,
        ['ลำดับ', 'ชื่อผู้ประกันตน', 'ค่าจ้าง', 'เงินสมทบลูกจ้าง', 'เงินสมทบนายจ้าง']],
    [2, 'vat', 'ตรวจสอบใบกำกับภาษีซื้อก่อนยื่น ภ.พ.30', 219,
        ['เลขที่', 'ผู้ขาย', 'มูลค่า', 'VAT', 'ผลตรวจ']],
    [5, 'vat', 'คำนวณเฉลี่ยภาษีซื้อสำหรับกิจการที่มีทั้ง VAT และ Non-VAT', 390,
        ['เดือน', 'รายได้ VAT', 'รายได้ Non-VAT', 'ภาษีซื้อรวม', 'ภาษีซื้อที่ใช้ได้']],
    [6, 'vat', 'ทะเบียนใบกำกับภาษีขายพร้อมเลขที่อัตโนมัติ', 0,
        ['เลขที่', 'ชื่อลูกค้า', 'มูลค่า', 'VAT', 'รวมทั้งสิ้น']],
    [1, 'withholding-tax', 'พิมพ์หนังสือรับรองหัก ณ ที่จ่าย 50 ทวิ จาก Excel', 189,
        ['เลขที่', 'ผู้ถูกหัก', 'จำนวนเงิน', 'อัตรา', 'ภาษีที่หัก']],
    [2, 'withholding-tax', 'ตารางอัตราภาษีหัก ณ ที่จ่ายตามประเภทเงินได้', 0,
        ['ลำดับ', 'ประเภทเงินได้', 'บุคคลธรรมดา', 'นิติบุคคล', 'แบบที่ยื่น']],
    [1, 'financial-statements', 'งบการเงินครบชุดสำหรับบริษัทจำกัด (NPAEs)', 690,
        ['รายการ', 'หมายเหตุ', 'ปีปัจจุบัน', 'ปีก่อน', 'ผลต่าง']],
    [5, 'financial-statements', 'วิเคราะห์อัตราส่วนทางการเงิน 20 ตัว', 329,
        ['ลำดับ', 'อัตราส่วน', 'ปีปัจจุบัน', 'ปีก่อน', 'ค่าเฉลี่ย']],
    [5, 'financial-statements', 'กระดาษทำการปิดงบสิ้นปี', 450,
        ['รหัส', 'ชื่อบัญชี', 'งบทดลอง', 'รายการปรับปรุง', 'หลังปรับปรุง']],
    [4, 'financial-statements', 'งบกำไรขาดทุนรายเดือนแบบเข้าใจง่าย', 159,
        ['ลำดับ', 'รายการ', 'รายได้', 'ค่าใช้จ่าย', 'กำไรสุทธิ']],
    [3, 'fixed-assets', 'ทะเบียนคุมทรัพย์สินพร้อมป้ายรหัสติดเครื่อง', 169,
        ['รหัส', 'รายการ', 'สถานที่ตั้ง', 'ผู้ดูแล', 'ราคาทุน']],
    [1, 'fixed-assets', 'ใบตรวจนับทรัพย์สินประจำปี', 79,
        ['รหัส', 'รายการ', 'จำนวนตามบัญชี', 'จำนวนที่นับได้', 'ผลต่าง']],
    [6, 'inventory-costing', 'สต๊อกการ์ดแบบ FIFO สำหรับร้านค้า', 239,
        ['วันที่', 'สินค้า', 'รับเข้า', 'จ่ายออก', 'คงเหลือ']],
    [5, 'inventory-costing', 'คำนวณต้นทุนผลิตต่อหน่วยสำหรับโรงงานขนาดเล็ก', 490,
        ['รหัส', 'สินค้า', 'วัตถุดิบ', 'ค่าแรง', 'ค่าโสหุ้ย', 'ต้นทุนต่อหน่วย']],
    [4, 'inventory-costing', 'ต้นทุนเมนูอาหารและราคาขายสำหรับร้านอาหาร', 199,
        ['ลำดับ', 'เมนู', 'ต้นทุนวัตถุดิบ', 'ราคาขาย', 'กำไรขั้นต้น']],
    [2, 'budget-cashflow', 'งบประมาณรายจ่ายประจำปีแยกตามแผนก', 279,
        ['ลำดับ', 'แผนก', 'งบประมาณ', 'ใช้จริง', 'คงเหลือ']],
    [3, 'budget-cashflow', 'บันทึกรายรับ-รายจ่ายร้านค้ารายวัน', 0,
        ['วันที่', 'รายการ', 'รายรับ', 'รายจ่าย', 'คงเหลือ']],
    [1, 'budget-cashflow', 'คำนวณจุดคุ้มทุนและวางแผนกำไร', 149,
        ['ลำดับ', 'สินค้า', 'ต้นทุนคงที่', 'ต้นทุนผันแปร', 'จุดคุ้มทุน']],
    [2, 'personal-tax-planning', 'วางแผนภาษีสำหรับฟรีแลนซ์และเงินได้ 40(2)', 199,
        ['ลำดับ', 'รายการ', 'เงินได้', 'หักค่าใช้จ่าย', 'เงินได้สุทธิ']],
    [2, 'personal-tax-planning', 'เปรียบเทียบภาษีบุคคลธรรมดากับจดบริษัท', 359,
        ['ลำดับ', 'รายการ', 'บุคคลธรรมดา', 'นิติบุคคล', 'ส่วนต่าง']],
    [4, 'personal-tax-planning', 'บันทึกรายได้ค่าเช่าและภาษีสำหรับเจ้าของบ้านเช่า', 129,
        ['เดือน', 'ผู้เช่า', 'ค่าเช่า', 'ค่าใช้จ่าย', 'รับสุทธิ']],
    [3, 'business-forms', 'ชุดใบเสนอราคา ใบแจ้งหนี้ และใบเสร็จรับเงิน', 119,
        ['ลำดับ', 'รายการ', 'จำนวน', 'ราคาต่อหน่วย', 'รวม']],
    [3, 'business-forms', 'เอกสารเบิกเงินสดย่อยและใบสำคัญจ่าย', 89,
        ['เลขที่', 'รายการ', 'จำนวนเงิน', 'VAT', 'รวมจ่าย']],
    [6, 'business-forms', 'ใบสั่งซื้อและใบรับสินค้า', 0,
        ['ลำดับ', 'สินค้า', 'จำนวนสั่ง', 'จำนวนรับ', 'ค้างรับ']],
    [1, 'business-forms', 'เช็กลิสต์เอกสารส่งสำนักงานบัญชีทุกเดือน', 0,
        ['ลำดับ', 'เอกสาร', 'จำนวนชุด', 'ส่งแล้ว', 'คงค้าง']],
    [5, 'ebook', 'คู่มือปิดงบด้วยตัวเองสำหรับเจ้าของกิจการ', 390,
        ['บทที่', 'หัวข้อ', 'จำนวนหน้า', 'แบบฝึกหัด']],
    [2, 'ebook', 'ปฏิทินภาษีทั้งปีสำหรับ SME', 0,
        ['ลำดับ', 'แบบที่ยื่น', 'วันครบกำหนด', 'ค่าปรับ']],
    [4, 'ebook', 'คู่มือเริ่มทำบัญชีร้านออนไลน์', 159,
        ['บทที่', 'หัวข้อ', 'จำนวนหน้า', 'แบบฝึกหัด']],
];

// ชนิดไฟล์ตามชื่อสินค้า แล้วตามหมวด ที่เหลือเป็น xlsx (ตัวแรกต้องเป็น csv เพราะ tests/shop/shop-e2e.php ตรวจ demo-payroll.csv)
$typeByTitle = [
    'ไฟล์ Excel คำนวณเงินเดือน ประกันสังคม และภาษีหัก ณ ที่จ่าย (ภ.ง.ด.1)' => 'csv', 'ผังบัญชีมาตรฐานสำหรับธุรกิจซื้อมาขายไป' => 'csv',
    'ทะเบียนใบกำกับภาษีขายพร้อมเลขที่อัตโนมัติ' => 'csv', 'ตารางอัตราภาษีหัก ณ ที่จ่ายตามประเภทเงินได้' => 'pdf', 'ใบตรวจนับทรัพย์สินประจำปี' => 'docx',
    'งบการเงินครบชุดสำหรับบริษัทจำกัด (NPAEs)' => 'zip', 'กระดาษทำการปิดงบสิ้นปี' => 'zip', 'ชุดใบเสนอราคา ใบแจ้งหนี้ และใบเสร็จรับเงิน' => 'zip',
];
$typeByCat = ['business-forms' => 'docx', 'ebook' => 'pdf'];

/** แถวตัวอย่าง: ลำดับ, ข้อความ, ที่เหลือเป็นตัวเลข (ได้ค่าเดิมทุกครั้ง รูปตัวอย่างจึงตรงกับในไฟล์) */
function demo_rows(string $title, array $cols, int $n): array
{
    mt_srand(crc32($title));
    $rows = [];
    for ($r = 1; $r <= $n; $r++) {
        $rows[] = array_map(fn($i) => $i === 0 ? $r : ($i === 1 ? "ตัวอย่าง $r" : mt_rand(1000, 90000)), array_keys($cols));
    }
    return $rows;
}

function demo_zip(array $entries): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('สร้างไฟล์ zip ไม่ได้');
    foreach ($entries as $name => $body) $zip->addFromString($name, $body);
    $zip->close();
    $bytes = file_get_contents($tmp);
    unlink($tmp);
    return $bytes;
}

/** เนื้อไฟล์ที่เปิดได้จริงตามชนิด */
function demo_file(string $type, string $title, array $cols): string
{
    $rows = demo_rows($title, $cols, 20);
    $x = fn($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES);
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $pkg = 'http://schemas.openxmlformats.org/package/2006';
    $doc = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $rels = fn(string $target) => "$xml<Relationships xmlns=\"$pkg/relationships\"><Relationship Id=\"rId1\" Type=\"$doc/officeDocument\" Target=\"$target\"/></Relationships>";
    $types = fn(string $overrides) => "$xml<Types xmlns=\"$pkg/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>$overrides</Types>";

    if ($type === 'csv') {   // UTF-8 BOM เปิดใน Excel ภาษาไทยได้
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        foreach ([$cols, ...$rows] as $row) fputcsv($fh, $row, ',', '"', '');
        rewind($fh);
        return stream_get_contents($fh);
    }
    if ($type === 'xlsx') {
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $ct = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $text = fn($v, $s = 0) => "<c s=\"$s\" t=\"inlineStr\"><is><t>{$x($v)}</t></is></c>";
        $body = '<row>' . implode('', array_map(fn($c) => $text($c, 1), $cols)) . '</row>';
        foreach ($rows as $row) {
            $body .= '<row>';
            foreach ($row as $i => $v) $body .= $i === 1 ? $text($v) : '<c s="' . ($i ? 2 : 0) . "\"><v>$v</v></c>";
            $body .= '</row>';
        }
        $body .= '<row>' . $text('', 1) . $text('รวม', 1);
        for ($i = 2; $i < count($cols); $i++) {
            $col = chr(65 + $i);
            $body .= "<c s=\"3\"><f>SUM({$col}2:{$col}21)</f><v>" . array_sum(array_column($rows, $i)) . '</v></c>';
        }
        $body .= '</row>';
        return demo_zip([
            '[Content_Types].xml' => $types("<Override PartName=\"/xl/workbook.xml\" ContentType=\"$ct.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"$ct.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"$ct.styles+xml\"/>"),
            '_rels/.rels' => $rels('xl/workbook.xml'),
            'xl/workbook.xml' => "$xml<workbook xmlns=\"$main\" xmlns:r=\"$doc\"><sheets><sheet name=\"ข้อมูล\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => "$xml<Relationships xmlns=\"$pkg/relationships\"><Relationship Id=\"rId1\" Type=\"$doc/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"$doc/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => "$xml<styleSheet xmlns=\"$main\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Tahoma\"/></font><font><b/><sz val=\"11\"/><name val=\"Tahoma\"/></font></fonts><fills count=\"3\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill><fill><patternFill patternType=\"solid\"><fgColor rgb=\"FFE6F2EF\"/></patternFill></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"4\"><xf xfId=\"0\"/><xf xfId=\"0\" fontId=\"1\" fillId=\"2\" applyFont=\"1\" applyFill=\"1\"/><xf xfId=\"0\" numFmtId=\"4\" applyNumberFormat=\"1\"/><xf xfId=\"0\" numFmtId=\"4\" fontId=\"1\" fillId=\"2\" applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\"/></cellXfs></styleSheet>",
            'xl/worksheets/sheet1.xml' => "$xml<worksheet xmlns=\"$main\"><cols><col min=\"1\" max=\"" . count($cols) . "\" width=\"20\" customWidth=\"1\"/></cols><sheetData>$body</sheetData></worksheet>",
        ]);
    }
    if ($type === 'docx') {
        $para = fn($v, $size) => "<w:p><w:r><w:rPr><w:rFonts w:ascii=\"Tahoma\" w:hAnsi=\"Tahoma\" w:cs=\"Tahoma\"/><w:sz w:val=\"$size\"/><w:szCs w:val=\"$size\"/></w:rPr><w:t>{$x($v)}</w:t></w:r></w:p>";
        $width = intdiv(9000, count($cols));
        $table = '';
        foreach ([$cols, ...$rows] as $row) {
            $table .= '<w:tr>' . implode('', array_map(fn($v) => "<w:tc><w:tcPr><w:tcW w:w=\"$width\" w:type=\"dxa\"/></w:tcPr>" . $para(is_int($v) && $v >= 1000 ? number_format($v) : $v, 18) . '</w:tc>', $row)) . '</w:tr>';
        }
        $borders = implode('', array_map(fn($b) => "<w:$b w:val=\"single\" w:sz=\"4\" w:color=\"D2D8DE\"/>", ['top', 'left', 'bottom', 'right', 'insideH', 'insideV']));
        return demo_zip([
            '[Content_Types].xml' => $types('<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'),
            '_rels/.rels' => $rels('word/document.xml'),
            'word/document.xml' => "$xml<w:document xmlns:w=\"http://schemas.openxmlformats.org/wordprocessingml/2006/main\"><w:body>" . $para($title, 32) . $para('ข้อมูลสมมติสำหรับทดสอบระบบ', 20)
                . "<w:tbl><w:tblPr><w:tblW w:w=\"9000\" w:type=\"dxa\"/><w:tblBorders>$borders</w:tblBorders></w:tblPr><w:tblGrid>" . str_repeat("<w:gridCol w:w=\"$width\"/>", count($cols)) . "</w:tblGrid>$table</w:tbl>" . $para('', 20) . '</w:body></w:document>',
        ]);
    }
    if ($type === 'zip') {
        return demo_zip(['ไฟล์คำนวณ.xlsx' => demo_file('xlsx', $title, $cols), 'แบบฟอร์ม.docx' => demo_file('docx', $title, $cols), 'คู่มือ.pdf' => demo_file('pdf', $title, $cols)]);
    }
    // pdf: วางภาพตารางเต็มหน้า A4 แนวนอน จึงไม่ต้องฝังฟอนต์ไทย
    $png = demo_preview_png($title, $cols);
    $im = imagecreatefrompng($png);
    unlink($png);
    ob_start();
    imagejpeg($im, null, 88);
    $jpg = ob_get_clean();
    $draw = 'q 802 0 0 501 20 47 cm /I Do Q';
    $objects = [
        '<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids[3 0 R]/Count 1>>',
        '<</Type/Page/Parent 2 0 R/MediaBox[0 0 842 595]/Resources<</XObject<</I 4 0 R>>>>/Contents 5 0 R>>',
        '<</Type/XObject/Subtype/Image/Width ' . imagesx($im) . '/Height ' . imagesy($im) . '/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length ' . strlen($jpg) . ">>\nstream\n$jpg\nendstream",
        '<</Length ' . strlen($draw) . ">>\nstream\n$draw\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    $xref = "xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $i => $o) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n";
    }
    return $pdf . $xref . "trailer<</Size 6/Root 1 0 R>>\nstartxref\n" . strlen($pdf) . "\n%%EOF";
}

/** @return array{0:?array,1:?string} */
function demo_store_file(string $type, string $catSlug, string $title, array $cols): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'demo');
    file_put_contents($tmp, demo_file($type, $title, $cols));
    $res = Uploads::storeProductFile(['name' => "demo-$catSlug.$type", 'tmp_name' => $tmp, 'size' => filesize($tmp), 'error' => UPLOAD_ERR_OK]);
    unlink($tmp);
    return $res;
}

/** @return array{0:?string,1:?string} */
function demo_store_image(string $title, array $cols): array
{
    $png = demo_preview_png($title, $cols);
    $res = Uploads::storeImage(['name' => 'preview.png', 'tmp_name' => $png, 'size' => filesize($png), 'error' => UPLOAD_ERR_OK]);
    unlink($png);
    return $res;
}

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
    foreach (demo_rows($title, $cols, 12) as $r => $row) {
        $y = $y0 + ($r + 1) * $rowH;
        foreach ($row as $i => $v) {
            $txt = $i >= 2 ? number_format($v) . '.00' : (string) $v;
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

$made = $refreshed = 0;
foreach ($products as [$sellerNo, $catSlug, $title, $price, $cols]) {
    $sellerId = (int) $pdo->query("SELECT id FROM users WHERE email = 'demo$sellerNo@example.com'")->fetchColumn();
    if (!$sellerId) continue;
    $type = $typeByTitle[$title] ?? $typeByCat[$catSlug] ?? 'xlsx';
    $exists = $pdo->prepare('SELECT id FROM products WHERE seller_id = ? AND title = ?');
    $exists->execute([$sellerId, $title]);
    if ($pid = (int) $exists->fetchColumn()) {
        // มีอยู่แล้ว: แทนไฟล์และรูปตัวอย่างที่หายจากเครื่องหรือยังเป็นชนิดเก่า (ไม่แตะไฟล์ที่ผู้ขายอัปโหลดเอง)
        $st = $pdo->prepare('SELECT id, file_name, storage_path FROM product_files WHERE product_id = ? ORDER BY version DESC LIMIT 1');
        $st->execute([$pid]);
        $old = $st->fetch();
        if ($old && str_starts_with($old['file_name'], "demo-$catSlug.") && (Shop::fileMissing($pid) || $old['file_name'] !== "demo-$catSlug.$type")) {
            [$file, $err] = demo_store_file($type, $catSlug, $title, $cols);
            if ($err) { echo "ข้าม $title: $err\n"; continue; }
            $pdo->prepare('UPDATE product_files SET storage_path = ?, file_name = ?, size_bytes = ?, mime = ?, sha256 = ? WHERE id = ?')
                ->execute([$file['storage_path'], $file['file_name'], $file['size_bytes'], $file['mime'], $file['sha256'], $old['id']]);
            $pdo->prepare('UPDATE products SET file_types = ? WHERE id = ?')->execute([$type, $pid]);
            try { @unlink(Uploads::absolutePath($old['storage_path'])); } catch (Throwable) {}
            $refreshed++;
        }
        $images = Shop::images($pid);
        if ($images && !existing_images($images)) {
            [$img] = demo_store_image($title, $cols);
            if ($img) $pdo->prepare('UPDATE product_images SET url = ? WHERE id = ?')->execute([$img, $images[0]['id']]);
        }
        continue;
    }

    if (!Shop::sellerAccount($sellerId)) {
        Shop::saveSellerAccount($sellerId, ['legal_name' => "ผู้ขายตัวอย่าง $sellerNo", 'tax_id' => '1234567890121', 'bank_code' => 'KBANK', 'bank_account' => '0001112223',
            'address' => "$sellerNo/1 ถนนตัวอย่าง แขวงตัวอย่าง เขตตัวอย่าง กรุงเทพมหานคร 10100"]);
    }

    [$file, $err] = demo_store_file($type, $catSlug, $title, $cols);
    if ($err) { echo "ข้าม $title: $err\n"; continue; }

    [$img] = demo_store_image($title, $cols);

    $pid = Shop::saveProduct($sellerId, [
        'title' => $title, 'category_id' => (int) $catIds[$catSlug], 'price_satang' => $price * 100, 'license_type' => 'single_business',
        'description' => "ข้อมูลตัวอย่างสำหรับทดสอบระบบ\n\nสิ่งที่ได้รับ:\n• ไฟล์พร้อมใช้ " . implode(', ', array_filter($cols)) . "\n• คำอธิบายวิธีใช้งานในไฟล์\n\nเหมาะสำหรับ: กิจการขนาดเล็กและสำนักงานบัญชี",
    ], null, $file, $img ? [$img] : [], [], true);
    Shop::approve($pid);
    // กระจายวันวางขายย้อนหลัง 95–180 วัน (ก่อนคำสั่งซื้อตัวอย่างทุกรายการ)
    $at = date('Y-m-d H:i:s', strtotime('-' . (95 + crc32($title) % 86) . ' days'));
    $pdo->prepare('UPDATE products SET created_at = ?, submitted_at = ?, approved_at = ? WHERE id = ?')->execute([$at, $at, $at, $pid]);
    $pdo->prepare('UPDATE product_files SET created_at = ?, approved_at = ? WHERE product_id = ?')->execute([$at, $at, $pid]);
    $made++;
}
echo "สร้างสินค้าตัวอย่าง $made รายการ เปลี่ยนไฟล์ของสินค้าตัวอย่างเดิม $refreshed รายการ\n";

// ---------------- ผู้ซื้อ คำสั่งซื้อ (ไฟล์ของฉัน) และรีวิวสินค้า ----------------
foreach (['กานต์ ผู้ซื้อตัวอย่าง', 'พิมพ์ ผู้ซื้อตัวอย่าง', 'ร้านกาแฟตัวอย่าง', 'บริษัท ตัวอย่างเทรดดิ้ง จำกัด', 'ณัฐ ผู้ซื้อตัวอย่าง', 'ร้านออนไลน์ตัวอย่าง'] as $i => $name) {
    $email = 'demo' . ($i + 7) . '@example.com';
    if (!Auth::emailExists($email)) Auth::register($email, 'demo1234', $name, 'buyer');
}
// [คะแนน, ความเห็น]
$comments = [
    [5, 'ใช้งานง่ายมาก กรอกแล้วคำนวณให้เลย'], [5, 'ประหยัดเวลาไปเยอะ แนะนำครับ'], [4, 'ดีค่ะ แต่อยากให้มีวิดีโอสอนด้วย'], [5, 'สูตรถูกต้อง ตรวจกับของเดิมแล้วตรงกัน'],
    [4, 'คุ้มราคา ปรับใช้กับร้านได้เลย'], [3, 'ใช้ได้ แต่ต้องปรับหัวตารางเองนิดหน่อย'], [5, ''], [4, 'หน้าตาเรียบร้อย พิมพ์ออกมาสวย'],
];
$demoUsers = "SELECT id FROM users WHERE email LIKE 'demo%@example.com'";
$catalog = $pdo->query("SELECT id, seller_id, price_satang, approved_at FROM products WHERE status = 'approved' AND seller_id IN ($demoUsers) ORDER BY id")->fetchAll();
$buyers = [];   // id => จำนวนไฟล์ที่ควรมี
foreach ($pdo->query("SELECT id, role FROM users WHERE email LIKE 'demo%@example.com' ORDER BY id")->fetchAll() as $u) {
    $buyers[(int) $u['id']] = $u['role'] === 'buyer' ? 14 : 6;
}
if ($extraBuyer !== null) {
    $st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $st->execute([mb_strtolower($extraBuyer)]);
    $extraId = (int) $st->fetchColumn();
    $buyers[$extraId] = 24;
}

// ใบเสร็จของคำสั่งซื้อตัวอย่างไม่ต้องส่งจริง: พักไว้ในคิวแล้วลบทิ้งท้ายขั้นตอนนี้
$GLOBALS['config']['mail']['send_immediately'] = false;
$lastMail = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM email_outbox')->fetchColumn();
$noInvoice = ['name' => '', 'tax_id' => '', 'address' => ''];
$orders = $reviews = 0;
try {
    foreach ($buyers as $uid => $want) {
        // เรียงสินค้าแบบสุ่มที่ได้ผลเดิมทุกครั้ง รันซ้ำจึงไม่ซื้อเพิ่ม
        $pick = array_filter($catalog, fn($p) => (int) $p['seller_id'] !== $uid);
        usort($pick, fn($a, $b) => crc32("$uid-{$a['id']}") <=> crc32("$uid-{$b['id']}"));
        $extra = array_slice($pick, $want, 2);
        $pick = array_values(array_filter(array_slice($pick, 0, $want), fn($p) => !Shop::owns($uid, (int) $p['id'])));
        for ($n = 0; $pick; $n++) {
            $items = array_splice($pick, 0, 1 + $n % 3);
            $seed = crc32("$uid-order-{$items[0]['id']}");
            $o = Shop::createOrder($uid, $items, $noInvoice);
            $oid = (int) $o['id'];
            if ($o['status'] === 'pending') Shop::markPaid($oid, 'mock', "DEMO-$oid", $seed % 2 ? 'promptpay' : 'card', null);
            // ซื้อย้อนหลังไม่เกิน 90 วัน และต้องหลังวันวางขายของทุกไฟล์ในคำสั่งซื้อ
            $age = time() - max(array_map(fn($p) => (int) strtotime((string) $p['approved_at']), $items));
            $paid = time() - $seed % max(1, min(90 * 86400, $age));
            $at = date('Y-m-d H:i:s', $paid);
            $pdo->prepare('UPDATE orders SET created_at = ?, paid_at = ? WHERE id = ?')->execute([$at, $at, $oid]);
            $pdo->prepare('UPDATE payments SET created_at = ? WHERE order_id = ?')->execute([$at, $oid]);
            $orders++;
            foreach ($items as $it) {
                $k = crc32("$uid-use-{$it['id']}");
                $later = date('Y-m-d H:i:s', min(time(), $paid + 3600 * (1 + $k % 48)));
                if ($k % 4) {
                    $pdo->prepare('UPDATE entitlements SET download_count = ?, last_download = ? WHERE user_id = ? AND product_id = ?')
                        ->execute([1 + $k % 5, $later, $uid, $it['id']]);
                }
                // รีวิวเฉพาะบัญชีตัวอย่าง ไม่เขียนความเห็นในชื่อบัญชีจริง
                if ($uid !== ($extraId ?? 0) && $k % 5 < 3 && !Shop::hasReviewed($uid, (int) $it['id'])) {
                    [$rating, $comment] = $comments[intdiv($k, 5) % count($comments)];
                    Shop::addReview($uid, (int) $it['id'], $rating, $comment);
                    $pdo->prepare('UPDATE reviews SET created_at = ? WHERE user_id = ? AND product_id = ?')->execute([$later, $uid, $it['id']]);
                    $reviews++;
                }
            }
        }
        // ผู้ซื้อตัวอย่างคนละ 1 คำสั่งซื้อที่ยังไม่ชำระ
        $extra = array_filter($extra, fn($p) => (int) $p['price_satang'] > 0 && !Shop::owns($uid, (int) $p['id']));
        if ($want === 14 && $extra && !Shop::pendingOrders($uid)) Shop::createOrder($uid, $extra, $noInvoice);
    }
} finally {
    $pdo->exec("DELETE FROM email_outbox WHERE id > $lastMail AND status = 'queued' AND template IN ('order_paid_buyer', 'order_sold_seller')");
}
echo "สร้างคำสั่งซื้อที่ชำระแล้ว $orders รายการ รีวิวสินค้า $reviews รายการ\n";

// ---------------- คำขอติดต่อ และปรึกษาด่วน ----------------
$leadMsgs = ['อยากให้ช่วยทำบัญชีรายเดือน มีเอกสารประมาณ 50 ใบ', 'ขอใบเสนอราคาปิดงบปีนี้ครับ', 'ต้องการจดทะเบียนบริษัทและจด VAT', 'สอบถามค่าบริการยื่นภาษีประจำปีค่ะ', 'มีพนักงาน 8 คน อยากให้ทำเงินเดือนให้'];
$leads = 0;
$customers = $pdo->query("SELECT id FROM users WHERE email LIKE 'demo%@example.com' AND role = 'buyer' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
for ($no = 1; $no <= 6; $no++) {
    $acc = Accountants::findByUser((int) $pdo->query("SELECT id FROM users WHERE email = 'demo$no@example.com'")->fetchColumn());
    if (!$acc) continue;
    $accId = (int) $acc['id'];
    if (!Accountants::leads($accId)) {
        foreach ($leadMsgs as $k => $msg) {
            Accountants::addLead($accId, ['name' => 'ลูกค้าตัวอย่าง ' . ($k + 1), 'phone' => "080000$no" . "00$k", 'email' => "customer$k@example.com",
                'message' => $msg, 'source' => $k % 2 ? 'tax_calculator' : 'directory']);
            $pdo->prepare('UPDATE leads SET status = ?, created_at = ? WHERE id = ?')
                ->execute([['new', 'new', 'contacted', 'closed', 'new'][$k], date('Y-m-d H:i:s', strtotime('-' . ($k * 6 + $no) . ' days')), (int) $pdo->lastInsertId()]);
            $leads++;
        }
    }
    if (in_array($no, [4, 6], true) || Consultations::offerForAccountant($accId)) continue;
    $offer = Consultations::saveOffer($accId, ['is_active' => 1, 'duration_minutes' => $no % 2 ? 30 : 15, 'price_baht' => (string) (390 + $no * 100),
        'topics' => 'ภาษีบุคคล, ภาษี SME, วางระบบบัญชี', 'intro' => 'ข้อมูลตัวอย่างสำหรับทดสอบระบบ', 'meeting_note' => 'ส่งลิงก์ประชุมก่อนเวลานัด']);
    foreach ($customers as $k => $cid) {
        // คนละวัน เวลา 10:00 และเลี่ยงวันอาทิตย์ซึ่งจองไม่ได้
        $day = new DateTimeImmutable('+' . (2 + $k * 2) . ' days 10:00', new DateTimeZone('Asia/Bangkok'));
        if ($day->format('N') === '7') $day = $day->modify('+1 day');
        $bid = Consultations::createBooking($offer, (int) $cid, ['scheduled_at' => $day->format('Y-m-d\TH:i'), 'topic' => 'ปรึกษาภาษีกิจการ', 'question' => $leadMsgs[$k % 5], 'contact_phone' => "080000000$k"]);
        $status = ['requested', 'payment_pending', 'cancelled'][$k % 3];
        $pdo->prepare('UPDATE consultation_bookings SET status = ? WHERE id = ?')->execute([$status, $bid]);
    }
}
echo "สร้างคำขอติดต่อ $leads รายการ\n";
