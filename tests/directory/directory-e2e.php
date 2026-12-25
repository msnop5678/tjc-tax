<?php
// ทดสอบทำเนียบนักบัญชีผ่าน HTTP จริง (ต้องเปิด Apache + รัน tools/dev/seed-demo.php ก่อน)
// รัน: php tests/directory/directory-e2e.php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

require __DIR__ . '/../support/lib-http.php';

$stamp = time();
$mailMark = outbox_mark();
$email = "e2e{$stamp}@example.com";
$office = "E2E Test Office $stamp";

echo "หน้าค้นหา\n";
$guest = new Client();
$guest->get('accountants.php');
check('หน้า accountants.php โหลดได้', $guest->status === 200 && noPhpErrors($guest));
preg_match_all('/<a class="acc-card[^"]*"/', $guest->body, $m);
check('แสดงสำนักงานตัวอย่างอย่างน้อย 6 แห่ง', count($m[0]) >= 6, count($m[0]) . ' แห่ง');
$firstName = preg_match('/<h2>([^<]+)<\/h2>/', $guest->body, $mm) ? $mm[1] : '';
check('แพ็กเกจ premium ขึ้นก่อน', str_contains($firstName, 'ดีเอ็น'), $firstName);
$guest->get('accountants.php?province=' . rawurlencode('เชียงใหม่'));
preg_match_all('/<a class="acc-card/', $guest->body, $m);
check('กรองจังหวัดเชียงใหม่ได้ 1 แห่ง', count($m[0]) === 1, count($m[0]) . ' แห่ง');
$guest->get('accountants.php?province=' . rawurlencode('<script>'));
check('จังหวัดที่ไม่มีอยู่จริงถูกละเว้น ไม่สะท้อนกลับในหน้า', !str_contains($guest->body, '<script>') && $guest->status === 200);
$guest->get('accountants.php?q=' . rawurlencode("'; DROP TABLE users; --"));
check('คำค้นแปลก ๆ ไม่ทำให้ error', $guest->status === 200 && noPhpErrors($guest));

echo "ตัวกรองรูปแบบงาน / ตำแหน่ง\n";
$guest->get('accountants.php?work=fulltime');
check('กรองงานประจำ: เห็นขอนแก่น (fulltime) ไม่เห็นเชียงใหม่ (freelance)', str_contains($guest->body, 'ขอนแก่น แอคเคาท์') && !str_contains($guest->body, '>เชียงใหม่การบัญชี<') && noPhpErrors($guest));
check('คนที่เลือก "ได้ทั้งสองแบบ" ขึ้นในงานประจำด้วย', str_contains($guest->body, 'ดีเอ็น แอคเคาน์ติ้ง'));
$guest->get('accountants.php?work=freelance');
check('กรองฟรีแลนซ์: เห็นเชียงใหม่ ไม่เห็นขอนแก่น', str_contains($guest->body, '>เชียงใหม่การบัญชี<') && !str_contains($guest->body, 'ขอนแก่น แอคเคาท์'));
check('การ์ดแสดงป้ายรูปแบบงาน', str_contains($guest->body, 'class="work-badge work-freelance"'));
$cpa = (int) Database::pdo()->query("SELECT id FROM positions WHERE name = 'ผู้สอบบัญชีรับอนุญาต (CPA)'")->fetchColumn();
$guest->get("accountants.php?position=$cpa");
preg_match_all('/<a class="acc-card/', $guest->body, $m);
check('กรองตำแหน่ง CPA ได้ 2 แห่ง (demo1, demo5)', count($m[0]) === 2, count($m[0]) . ' แห่ง');
$guest->get('accountants.php?work=evil&position=99999');
check('ค่าตัวกรองแปลก ๆ ถูกละเว้น (แสดงทั้งหมด)', $guest->status === 200 && noPhpErrors($guest) && preg_match_all('/<a class="acc-card/', $guest->body) >= 6);
$guest->get('api/address.php?zip=34130');
$api = json_decode($guest->body, true);
check('API ที่อยู่: 34130 → ตระการพืชผล อุบลราชธานี', ($api['items'][0]['district'] ?? '') === 'ตระการพืชผล' && ($api['items'][0]['province'] ?? '') === 'อุบลราชธานี' && count($api['items']) >= 20, (string) count($api['items'] ?? []));
$guest->get('api/address.php?zip=abc');
check('API ที่อยู่: รหัสผิด → รายการว่าง', (json_decode($guest->body, true)['items'] ?? null) === []);

echo "สมัครสมาชิก (ผู้ใช้ทั่วไป)\n";
$acc = new Client();
$acc->get('register.php?type=accountant');
check('หน้าสมัครไม่มีให้เลือกฝั่งแล้ว (สมัคร user เลย)', !str_contains($acc->body, 'name="is_accountant"') && str_contains($acc->body, 'name="type" value="accountant"'));
test_register($acc, ['display_name' => 'E2E', 'email' => $email, 'password' => 'short', 'password_confirm' => 'short', 'accept' => 1]);
check('รหัสผ่านสั้นเกินถูกปฏิเสธ', $acc->status === 200 && str_contains($acc->body, 'อย่างน้อย 8'));
test_register($acc, ['display_name' => 'E2E', 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'type' => 'accountant', 'accept' => 1]);
check('สมัครจากปุ่มนักบัญชี → พาไปฟอร์มผู้ให้บริการ', $acc->status === 302 && str_contains((string) $acc->location, 'account/provider.php'), (string) $acc->location);
check('สมัครแล้วยังเป็นลูกค้า (buyer)', Database::pdo()->query('SELECT role FROM users WHERE email = ' . Database::pdo()->quote($email))->fetchColumn() === 'buyer');
$acc->get('account/profile.php');
check('ยังไม่กรอกข้อมูลผู้ให้บริการ → ลงโปรไฟล์ไม่ได้ พาไปฟอร์ม', $acc->status === 302 && str_contains((string) $acc->location, 'account/provider.php'), (string) $acc->location);

echo "สมัครด้วยอีเมล + รหัส OTP\n";
$oEmail = "e2eotp$stamp@example.com";
$oCount = fn() => (int) Database::pdo()->query('SELECT COUNT(*) FROM users WHERE email = ' . Database::pdo()->quote($oEmail))->fetchColumn();
$ot = new Client();
$ot->get('register.php');
check('หน้าสมัครมีช่องอีเมล ไม่มีช่องชื่อผู้ใช้', str_contains($ot->body, 'name="email"') && !str_contains($ot->body, 'name="username"') && str_contains($ot->body, 'รับรหัสยืนยันทางอีเมล'));
$ot->get('register.php?step=code');
check('เข้าหน้ากรอกรหัสโดยไม่ได้สมัคร → กลับหน้าสมัคร', $ot->status === 302 && str_ends_with((string) $ot->location, 'register.php'), (string) $ot->location);
$ot->get('register.php');
$oTel = '09' . substr((string) $stamp, -8);
$ot->post('register.php', ['display_name' => 'ทดสอบ OTP', 'email' => strtoupper($oEmail), 'phone' => '+66 ' . substr($oTel, 1), 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
check('ส่งฟอร์มแล้วไปหน้ากรอกรหัส', $ot->status === 302 && str_contains((string) $ot->location, 'register.php?step=code'), (string) $ot->location);
check('ยังไม่สร้างบัญชีจนกว่าจะกรอกรหัส', $oCount() === 0);
$ot->follow();
check('หน้ากรอกรหัสแสดงอีเมลที่ส่งไป', $ot->status === 200 && noPhpErrors($ot) && str_contains($ot->body, 'กรอกรหัสจากอีเมล') && str_contains($ot->body, $oEmail));
$ot->post('register.php?step=code', ['action' => 'resend']);
check('ขอรหัสใหม่ทันที → ต้องรอ', str_contains($ot->body, 'ขอรหัสใหม่ได้อีกครั้งใน'));
$oCode = test_mail_code($oEmail);
check('ส่งรหัส 6 หลักไปที่อีเมล', strlen($oCode) === 6);
$ot->post('register.php?step=code', ['code' => $oCode === '000000' ? '111111' : '000000']);
check('รหัสผิด → ไม่รับ ยังไม่มีบัญชี', $ot->status === 200 && str_contains($ot->body, 'รหัสไม่ถูกต้อง') && $oCount() === 0);
$ot->post('register.php?step=code', ['code' => substr($oCode, 0, 3) . ' ' . substr($oCode, 3)]);
check('รหัสถูก → สร้างบัญชีแล้วพาไปหน้าเข้าสู่ระบบ', $ot->status === 302 && str_contains((string) $ot->location, 'login.php?next=') && $oCount() === 1, (string) $ot->location);
$ot->follow();
check('หน้าเข้าสู่ระบบแจ้งสมัครสำเร็จ + กรอกอีเมลไว้ให้', str_contains($ot->body, 'สมัครสมาชิกเรียบร้อย') && str_contains($ot->body, 'value="' . $oEmail . '"'));
$ot->get('account/');
check('ยังไม่ล็อกอินอัตโนมัติหลังสมัคร', $ot->status === 302 && str_contains((string) $ot->location, 'login.php'));
$ot->get('login.php');
$ot->post('login.php', ['email' => $oEmail, 'password' => 'password123']);
check('ล็อกอินด้วยรหัสที่ตั้งตอนสมัครได้', $ot->status === 302 && str_ends_with((string) $ot->location, 'account/'), (string) $ot->location);
$oRow = Database::pdo()->query('SELECT * FROM users WHERE email = ' . Database::pdo()->quote($oEmail))->fetch();
check('บัญชีใหม่ยืนยันอีเมลแล้ว + ยอมรับเงื่อนไข', $oRow && $oRow['email_verified_at'] && $oRow['terms_accepted_at'] && $oRow['role'] === 'buyer');
check('ใส่เบอร์ตอนสมัคร → ใช้เข้าสู่ระบบได้ (เก็บแบบมาตรฐาน)', $oRow && $oRow['phone_login'] === $oTel);
$ot->get('account/');
check('เข้าหน้าบัญชีได้', $ot->status === 200 && str_contains($ot->body, 'ทดสอบ OTP'));
$ot2 = new Client();
$ot2->get('register.php');
$ot2->post('register.php', ['display_name' => 'ซ้ำ', 'email' => $oEmail, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
check('อีเมลที่สมัครแล้ว → ไม่ส่งรหัส', $ot2->status === 200 && str_contains($ot2->body, 'อีเมลนี้มีผู้ใช้แล้ว'));
$ot2->post('register.php', ['display_name' => 'ยกเลิก', 'email' => "e2ecancel$stamp@example.com", 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
test_mail_code("e2ecancel$stamp@example.com");
$ot2->get('register.php?cancel=1');
$ot2->get('register.php?step=code');
check('กดแก้ไขข้อมูล/ยกเลิก → เริ่มสมัครใหม่', $ot2->status === 302 && str_ends_with((string) $ot2->location, 'register.php'));
Database::pdo()->prepare('DELETE FROM users WHERE id = ?')->execute([(int) $oRow['id']]);

echo "บัญชีชื่อผู้ใช้เดิมยังเข้าสู่ระบบได้\n";
$uname = "e2eu$stamp";
$unId = Auth::register(Auth::loginToEmail($uname), 'password123', $uname, 'buyer');
$un2 = new Client();
$un2->get('login.php');
$un2->post('login.php', ['email' => " $uname ", 'password' => 'password123']);
check('เข้าสู่ระบบด้วยชื่อผู้ใช้ได้', $un2->status === 302);
$un3 = new Client();
$un3->get('login.php');
$un3->post('login.php', ['email' => $uname, 'password' => 'wrongpass1']);
check('ชื่อผู้ใช้ถูกแต่รหัสผิด → เข้าไม่ได้', $un3->status === 200 && str_contains($un3->body, 'ไม่ถูกต้อง'));
Database::pdo()->prepare('DELETE FROM users WHERE id = ?')->execute([$unId]);

echo "ฟอร์มข้อมูลผู้ให้บริการ\n";
test_verify_email($email);
$acc->get('account/provider.php');
check('หน้าฟอร์มโหลดได้', $acc->status === 200 && str_contains($acc->body, 'บันทึก และไปต่อ') && str_contains($acc->body, 'ที่อยู่ตามบัตรประชาชน') && noPhpErrors($acc));
check('มีตัวเลือก ฟรีแลนซ์ / งานประจำ และตำแหน่ง', str_contains($acc->body, 'value="freelance"') && str_contains($acc->body, 'value="fulltime"') && substr_count($acc->body, 'name="positions[]"') >= 10);
$pos = array_map('intval', array_slice(array_column(Providers::positions(), 'id'), 0, 2));
$nid = test_national_id();
$good = [
    'title' => 'นางสาว', 'first_name' => 'ทดสอบ', 'last_name' => 'ฟอร์มยาว', 'national_id' => substr($nid, 0, 1) . '-' . substr($nid, 1, 4) . '-' . substr($nid, 5),
    'address_line' => '99/9 หมู่ 2', 'postcode' => '34130', 'province' => 'อุบลราชธานี', 'district' => 'ตระการพืชผล', 'subdistrict' => 'กระเดียน',
    'work_type' => 'freelance', 'positions' => $pos, 'consent' => 1,
];
$acc->post('account/provider.php', ['title' => 'นาย']);
check('ฟอร์มว่าง → แจ้ง error ทุกช่องที่จำเป็น', $acc->status === 200 && str_contains($acc->body, 'กรุณากรอกชื่อ') && str_contains($acc->body, 'กรุณากรอกเลขบัตรประชาชน') && str_contains($acc->body, 'เลือกตำแหน่ง') && str_contains($acc->body, 'กรุณาเลือกรูปแบบงาน'));
$acc->post('account/provider.php', ['national_id' => '1234567890123'] + $good);
check('เลขบัตร checksum ผิด → บอกว่าหลักตรวจสอบไม่ตรง', $acc->status === 200 && str_contains($acc->body, 'ไม่ตรงกับหลักตรวจสอบ'));
$acc->post('account/provider.php', ['national_id' => '12345'] + $good);
check('เลขไม่ครบ → บอกจำนวนหลักที่กรอก', str_contains($acc->body, 'ตอนนี้กรอก 5 หลัก'));
$acc->post('account/provider.php', ['subdistrict' => 'ไม่มีตำบลนี้'] + $good);
check('ตำบลไม่ตรงรหัสไปรษณีย์ → ไม่รับ', $acc->status === 200 && str_contains($acc->body, 'ให้ตรงกับรหัสไปรษณีย์'));
check('กลับมาแก้ไข: ตัวเลือกอำเภอโหลดจากรหัสไปรษณีย์ (ไม่ต้องใช้ JS)', str_contains($acc->body, '<option selected>ตระการพืชผล</option>'));
$acc->post('account/provider.php', ['postcode' => '00001'] + $good);
check('รหัสไปรษณีย์ไม่มีจริง → ไม่รับ', $acc->status === 200 && str_contains($acc->body, 'ไม่พบรหัสไปรษณีย์นี้'));
$acc->post('account/provider.php', ['work_type' => 'parttime'] + $good);
check('รูปแบบงานนอกรายการ → ไม่รับ', $acc->status === 200 && str_contains($acc->body, 'กรุณาเลือกรูปแบบงาน'));
$acc->post('account/provider.php', ['consent' => ''] + $good);
check('ไม่ยินยอม PDPA → ไม่รับ', $acc->status === 200 && str_contains($acc->body, 'กรุณายินยอม'));
$thaiId = strtr($nid, ['0' => '๐', '1' => '๑', '2' => '๒', '3' => '๓', '4' => '๔', '5' => '๕', '6' => '๖', '7' => '๗', '8' => '๘', '9' => '๙']);
$acc->post('account/provider.php', ['national_id' => $thaiId] + $good);
check('บันทึกข้อมูลผู้ให้บริการ (กรอกเลขไทยได้) → ไปหน้าลงโปรไฟล์', $acc->status === 302 && str_contains((string) $acc->location, 'account/profile.php'), (string) $acc->location);
$uidE2E = (int) Database::pdo()->query('SELECT id FROM users WHERE email = ' . Database::pdo()->quote($email))->fetchColumn();
$pv = Providers::find($uidE2E);
check('บันทึกเลขบัตรเป็นตัวเลขล้วน 13 หลัก', ($pv['national_id'] ?? '') === $nid);
check('บันทึกตำแหน่งที่เลือก', ($pv['position_ids'] ?? []) === $pos, json_encode($pv['position_ids'] ?? []));
check('บทบาทผู้ใช้เปลี่ยนเป็น accountant', Database::pdo()->query("SELECT role FROM users WHERE id = $uidE2E")->fetchColumn() === 'accountant');
$acc->get('account/provider.php');
check('ตัวอย่างแสดงเลขบัตรแบบปิดบัง', str_contains($acc->body, Providers::maskId($nid)) && !str_contains($acc->body, 'id="pv-id">' . $nid));
$dup = new Client();
$dupEmail = "e2edup{$stamp}@example.com";
$dup->get('register.php');
test_register($dup, ['display_name' => 'ซ้ำ', 'email' => $dupEmail, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
test_verify_email($dupEmail);
$dup->get('account/provider.php');
$dup->post('account/provider.php', $good);
check('เลขบัตรเดียวกันใช้กับบัญชีอื่นไม่ได้', $dup->status === 200 && str_contains($dup->body, 'ถูกใช้ยืนยันตัวตนกับบัญชีอื่นแล้ว'));
$dup->get('account/products.php');
check('ลูกค้าที่ยังไม่ยืนยันตัวตน → หน้าลงขายบอกให้กรอกข้อมูลผู้ให้บริการ', str_contains($dup->body, 'กรอกข้อมูลผู้ให้บริการ')  && str_contains($dup->body, 'class="sell-gate"'));

echo "สร้างโปรไฟล์ในทำเนียบ\n";
$acc->get('account/profile.php');
check('หน้าสร้างโปรไฟล์โหลดได้ (จังหวัดเติมจากข้อมูลผู้ให้บริการ)', $acc->status === 200 && str_contains($acc->body, 'สร้างโปรไฟล์สำนักงาน') && str_contains($acc->body, '<option selected>อุบลราชธานี</option>') && noPhpErrors($acc));
$acc->post('account/profile.php', ['office_name' => $office, 'province' => 'ระยอง']);
check('ไม่เลือกบริการ → แจ้ง error', $acc->status === 200 && str_contains($acc->body, 'เลือกบริการอย่างน้อย 1 รายการ'));
$acc->post('account/profile.php', [
    'office_name' => $office, 'province' => 'ระยอง', 'district' => 'อำเภอเมืองระยอง', 'phone' => '081-234-5678',
    'description' => "บรรทัด 1\n<b>ไม่ควรเป็นตัวหนา</b>", 'services' => [1, 2], 'price' => [1 => '2,000', 2 => ''],
]);
check('บันทึกโปรไฟล์สำเร็จ', $acc->status === 302);
$profile = Database::pdo()->query('SELECT a.* FROM accountant_profiles a JOIN users u ON u.id = a.user_id WHERE u.email = ' . Database::pdo()->quote($email))->fetch();
check('slug สร้างจากชื่ออังกฤษ', $profile && preg_match('/^e2e-test-office-\d+-\d+$/', $profile['slug']), $profile['slug'] ?? '-');check('ราคา "2,000" บันทึกเป็น 2000', Accountants::serviceMap((int) $profile['id']) === [1 => 2000, 2 => null], json_encode(Accountants::serviceMap((int) $profile['id'])));

echo "หน้าโปรไฟล์ + ติดต่อ\n";
$slugUrl = 'accountant.php?slug=' . rawurlencode($profile['slug']);
$guest->get($slugUrl);
check('หน้าโปรไฟล์โหลดได้', $guest->status === 200 && str_contains($guest->body, e($office)) && noPhpErrors($guest));
check('หน้าโปรไฟล์แสดงรูปแบบงานและตำแหน่ง แต่ไม่แสดงเลขบัตร/นามสกุลเต็ม', str_contains($guest->body, 'work-badge work-freelance') && str_contains($guest->body, e(Providers::positions()[0]['name'])) && !str_contains($guest->body, $nid) && !str_contains($guest->body, 'ฟอร์มยาว'));
check('HTML ในคำอธิบายถูก escape', str_contains($guest->body, '&lt;b&gt;') && !str_contains($guest->body, '<b>ไม่ควร'));
$guest->get('accountant.php?slug=not-exist-xyz');
check('slug ไม่มีอยู่ → 404', $guest->status === 404);

echo "ใบอนุญาต CPA / TA\n";
$profileForm = ['office_name' => $office, 'province' => 'ระยอง', 'district' => 'อำเภอเมืองระยอง', 'phone' => '081-234-5678',
    'description' => "บรรทัด 1\n<b>ไม่ควรเป็นตัวหนา</b>", 'services' => [1, 2], 'price' => [1 => '2,000', 2 => '']];
$acc->get('account/profile.php');
$acc->post('account/profile.php', ['license_cpa' => '99999', 'license_ta' => '88888'] + $profileForm);
$guest->get($slugUrl);
check('กรอกเลข CPA/TA แต่ยังไม่ยืนยัน → ไม่แสดงป้ายใบอนุญาต', !str_contains($guest->body, 'เลขที่ 99999') && !str_contains($guest->body, 'เลขที่ 88888'));
$acc->get('account/profile.php');
check('หน้าแก้โปรไฟล์บอกว่ารอตรวจสอบ', str_contains($acc->body, 'ตอนนี้รอตรวจสอบ'));
Database::pdo()->prepare('UPDATE accountant_profiles SET is_verified = 1 WHERE id = ?')->execute([(int) $profile['id']]);
$guest->get($slugUrl);
check('แอดมินยืนยันแล้ว → แสดงป้าย CPA และ TA', str_contains($guest->body, 'เลขที่ 99999') && str_contains($guest->body, 'เลขที่ 88888'));
$acc->get('account/profile.php');
$acc->post('account/profile.php', ['license_cpa' => '99999', 'license_ta' => '88888', 'phone' => '081-111-2222'] + $profileForm);
check('แก้ช่องอื่น (ไม่แตะใบอนุญาต) → ยังยืนยันอยู่', $acc->status === 302 && (int) Database::pdo()->query('SELECT is_verified FROM accountant_profiles WHERE id = ' . (int) $profile['id'])->fetchColumn() === 1);
$acc->get('account/profile.php');
$acc->post('account/profile.php', ['license_cpa' => '77777', 'license_ta' => '88888'] + $profileForm);
check('เปลี่ยนเลข CPA หลังยืนยัน → กลับเป็นรอตรวจ', (int) Database::pdo()->query('SELECT is_verified FROM accountant_profiles WHERE id = ' . (int) $profile['id'])->fetchColumn() === 0);
$guest->get($slugUrl);
check('เลขใหม่ยังไม่แสดงจนกว่าจะตรวจ', !str_contains($guest->body, 'เลขที่ 77777') && !str_contains($guest->body, 'ยืนยันตัวตนแล้ว'));
$acc->get('account/profile.php');
$acc->post('account/profile.php', $profileForm);   // คืนค่าเดิม (ไม่มีใบอนุญาต) ให้ส่วนทดสอบถัดไป

$guest->get($slugUrl . '&from=tax');
check('มาจากโปรแกรมภาษี → source=tax_calculator', str_contains($guest->body, 'value="tax_calculator"'));
$guest->post($slugUrl, ['action' => 'lead', 'source' => 'tax_calculator', 'name' => 'ลูกค้าทดสอบ', 'phone' => '0899999999', 'message' => 'อยากให้ช่วยยื่นภาษี']);
check('ไม่ติ๊กยินยอม → แจ้ง error', $guest->status === 200 && str_contains($guest->body, 'กรุณายินยอม'));
$guest->post($slugUrl, ['action' => 'lead', 'source' => 'tax_calculator', 'name' => 'ลูกค้าทดสอบ', 'phone' => '0899999999', 'message' => 'อยากให้ช่วยยื่นภาษี', 'consent' => 1]);
check('ส่งคำขอติดต่อสำเร็จ', $guest->status === 302 && str_contains((string) $guest->location, 'sent=1'));
$guest->post($slugUrl, ['action' => 'lead', 'name' => 'bot', 'phone' => '0800000000', 'consent' => 1, 'website' => 'http://spam']);
$leadCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM leads WHERE accountant_id = ' . (int) $profile['id'])->fetchColumn();
check('honeypot กัน bot (บันทึกแค่ 1 รายการ)', $leadCount === 1, "$leadCount รายการ");
$guest->post($slugUrl, ['action' => 'lead', 'name' => 'x', 'phone' => '0800000000', 'consent' => 1], false);
check('ไม่มี CSRF token → 403', $guest->status === 403, (string) $guest->status);

echo "กล่องคำขอติดต่อ\n";
$acc->get('account/leads.php');
check('เห็นคำขอในหน้า leads', $acc->status === 200 && str_contains($acc->body, 'ลูกค้าทดสอบ') && str_contains($acc->body, 'โปรแกรมคำนวณภาษี'));
$leadId = (int) Database::pdo()->query('SELECT id FROM leads WHERE accountant_id = ' . (int) $profile['id'])->fetchColumn();
$acc->post('account/leads.php', ['lead_id' => $leadId, 'status' => 'contacted']);
check('เปลี่ยนสถานะเป็น "ติดต่อแล้ว"', Database::pdo()->query("SELECT status FROM leads WHERE id = $leadId")->fetchColumn() === 'contacted');

$other = new Client();
$other->get('login.php');
$other->post('login.php', ['email' => 'demo1@example.com', 'password' => 'wrong']);
check('รหัสผ่านผิด → เข้าไม่ได้', $other->status === 200 && str_contains($other->body, 'ไม่ถูกต้อง'));
$other->post('login.php', ['email' => 'demo1@example.com', 'password' => 'demo1234']);
check('demo1 เข้าสู่ระบบได้', $other->status === 302);
$other->get('account/leads.php');
$other->post('account/leads.php', ['lead_id' => $leadId, 'status' => 'closed']);
check('สำนักงานอื่นแก้สถานะคำขอของเราไม่ได้', Database::pdo()->query("SELECT status FROM leads WHERE id = $leadId")->fetchColumn() === 'contacted');
check('สำนักงานอื่นไม่เห็นคำขอของเรา', !str_contains($other->body, 'ลูกค้าทดสอบ'));

echo "รีวิว\n";
$other->get($slugUrl);
$other->post($slugUrl, ['action' => 'review', 'rating' => 4, 'comment' => 'ดีมาก']);
check('รีวิวได้', $other->status === 302);
$other->get($slugUrl);
$other->post($slugUrl, ['action' => 'review', 'rating' => 1, 'comment' => 'ซ้ำ']);
check('รีวิวซ้ำไม่ได้', str_contains($other->body, 'คุณรีวิวสำนักงานนี้แล้ว') || !str_contains($other->body, 'เขียนรีวิว'));
$acc->get($slugUrl);
$acc->post($slugUrl, ['action' => 'review', 'rating' => 5]);
check('รีวิวตัวเองไม่ได้', str_contains($acc->body, 'ไม่สามารถรีวิวสำนักงานของตัวเองได้'));
$p2 = Accountants::findBySlug($profile['slug']);
check('คะแนนเฉลี่ยอัปเดต = 4.00 (1 รีวิว)', $p2['rating_avg'] === '4.00' && (int) $p2['rating_count'] === 1, $p2['rating_avg'] . ' / ' . $p2['rating_count']);

echo "อื่น ๆ\n";
$guest2 = new Client();
$guest2->get('account/profile.php');
check('ยังไม่ล็อกอิน → พาไปหน้า login', $guest2->status === 302 && str_contains((string) $guest2->location, 'login.php'));
foreach (['https://evil.example/', '//evil.example', "/\t/evil.example", '/\\evil.example'] as $bad) {
    $guest2->get('login.php?next=' . rawurlencode($bad));
    check('next ภายนอกถูกแทนด้วยหน้าภายใน: ' . json_encode($bad, JSON_UNESCAPED_SLASHES), $guest2->status === 200 && !str_contains($guest2->body, 'evil.example'));
}
foreach (['', 'tax-calculator.php', 'account/', 'account/profile.php'] as $page) {
    $acc->get($page);
    check("หน้า /$page โหลดได้ ไม่มี PHP error", $acc->status === 200 && noPhpErrors($acc), (string) $acc->status);
}
$acc->get('register.php');
check('ล็อกอินแล้วเข้า register.php → พาไปหน้าบัญชี', $acc->status === 302 && str_contains((string) $acc->location, 'account/'));
$guest2->get('register.php');
check('หน้า register.php โหลดได้ (ยังไม่ล็อกอิน)', $guest2->status === 200 && noPhpErrors($guest2));

// เก็บกวาด
Database::pdo()->prepare('DELETE FROM users WHERE email IN (?, ?)')->execute([$email, $dupEmail]);
outbox_cleanup($mailMark);
finish();
