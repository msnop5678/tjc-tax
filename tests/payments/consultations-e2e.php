<?php
// ทดสอบการจองนัดไม่ให้เวลาซ้อน และการชำระค่าปรึกษาผ่าน Opn ปลอม
declare(strict_types=1);
define('BASE', 'http://127.0.0.1:8090/');
const FAKE = 'http://127.0.0.1:8765';
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../support/lib-http.php';
require __DIR__ . '/../../tools/dev/lib-cleanup.php';

$pdo = Database::pdo();
$stamp = time() . mt_rand(100, 999);
$stateFile = sys_get_temp_dir() . "/fake-consult-omise-$stamp.json";
$env = [
    'PAYMENT_PROVIDER' => 'omise', 'OMISE_PUBLIC_KEY' => 'pkey_test_fake', 'OMISE_SECRET_KEY' => 'skey_test_fake',
    'OMISE_API_BASE' => FAKE, 'SITE_URL' => 'http://127.0.0.1:8090', 'FAKE_OMISE_STATE' => $stateFile,
    ...test_server_env(8090, 8765),
];
$procs = [];
foreach ([['127.0.0.1:8765', __DIR__ . '/../support/fake-omise.php'], ['127.0.0.1:8090', __DIR__ . '/../app-router.php']] as [$addr, $router]) {
    $procs[] = proc_open([PHP_BINARY, '-S', $addr, $router], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, dirname(__DIR__, 2), $env);
}
for ($i = 0; $i < 50; $i++) {
    if (@file_get_contents(BASE . 'index.php') !== false && @fsockopen('127.0.0.1', 8765)) break;
    usleep(100000);
}

$testUsers = [];
$mark = outbox_mark();
$fake = fn(string $path) => json_decode((string) @file_get_contents(FAKE . $path), true);
$register = function (Client $client, string $email, string $name) use ($pdo, &$testUsers): int {
    $client->get('register.php');
    test_register($client, ['display_name' => $name, 'email' => $email, 'password' => 'password123', 'password_confirm' => 'password123', 'accept' => 1]);
    $id = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();
    $testUsers[] = $id;
    return $id;
};
$schedule = new DateTimeImmutable('+2 days', new DateTimeZone('Asia/Bangkok'));
$schedule = $schedule->setTime(10, 0);
while ((int) $schedule->format('N') > 6) $schedule = $schedule->modify('+1 day');
$book = function (Client $client, string $slug, DateTimeImmutable $at) use ($stamp): Client {
    $path = 'consultation-book.php?slug=' . rawurlencode($slug);
    $client->get($path);
    return $client->post($path, [
        'scheduled_at' => $at->format('Y-m-d\TH:i'),
        'topic' => 'ทดสอบการนัดหมาย ' . $stamp,
        'question' => 'รายละเอียดสำหรับทดสอบระบบ',
    ]);
};

try {
    $expert = new Client();
    $expertEmail = "consult-expert-$stamp@example.com";
    $expertId = $register($expert, $expertEmail, 'ผู้เชี่ยวชาญทดสอบ');
    $pdo->prepare("UPDATE users SET role='accountant' WHERE id=?")->execute([$expertId]);
    $pdo->prepare('INSERT INTO accountant_profiles (user_id,office_name,slug,province) VALUES (?,?,?,?)')
        ->execute([$expertId, 'สำนักงานทดสอบปรึกษา', "consult-$stamp", 'กรุงเทพมหานคร']);
    $accountantId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO consultation_offers (accountant_id,is_active,duration_minutes,price_satang) VALUES (?,1,30,39000)')
        ->execute([$accountantId]);
    $slug = "consult-$stamp";

    $customer = new Client();
    $customerId = $register($customer, "consult-customer-$stamp@example.com", 'ลูกค้าทดสอบ');
    echo "การจองและการชำระค่าปรึกษา\n";
    $book($customer, $slug, $schedule);
    $bookingId = (int) $pdo->query("SELECT id FROM consultation_bookings WHERE customer_id=$customerId ORDER BY id DESC LIMIT 1")->fetchColumn();
    check('คำขอใหม่รอผู้เชี่ยวชาญตอบรับก่อนชำระเงิน', $bookingId > 0
        && $pdo->query("SELECT status FROM consultation_bookings WHERE id=$bookingId")->fetchColumn() === 'requested');

    $overlap = $book($customer, $slug, $schedule->modify('+15 minutes'));
    check('ปฏิเสธเวลาที่ทับซ้อนกับนัด 30 นาที', $overlap->status === 200 && str_contains($overlap->body, 'ทับซ้อนกับนัดอื่น'));
    $late = $book($customer, $slug, $schedule->setTime(18, 45));
    check('ปฏิเสธเวลาที่นัด 30 นาทีจะสิ้นสุดหลัง 19:00', $late->status === 200 && str_contains($late->body, 'สิ้นสุดไม่เกิน 19:00'));

    $expert->get('account/consultations.php');
    $expert->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $bookingId, 'status' => 'confirmed']);
    check('ผู้เชี่ยวชาญเปลี่ยนคำขอเป็นยืนยันโดยไม่รับเงินไม่ได้', $pdo->query("SELECT status FROM consultation_bookings WHERE id=$bookingId")->fetchColumn() === 'requested'
        && str_contains($expert->body, 'ชำระเงินก่อนยืนยันนัด'));
    $expert->get('account/consultations.php');
    $expert->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $bookingId, 'status' => 'payment_pending']);
    check('ผู้เชี่ยวชาญตอบรับแล้วเปลี่ยนสถานะเป็นรอชำระเงิน', $pdo->query("SELECT status FROM consultation_bookings WHERE id=$bookingId")->fetchColumn() === 'payment_pending');

    $customer->get('account/consultations.php');
    check('ลูกค้าเห็นปุ่มชำระเงินหลังผู้เชี่ยวชาญตอบรับ', str_contains($customer->body, 'consultation-pay.php?booking=' . $bookingId));

    echo "นัดของคนอื่น\n";
    $row = fn(): array => $pdo->query("SELECT status, meeting_url, provider_note FROM consultation_bookings WHERE id=$bookingId")->fetch();
    $attempts = fn(): int => (int) $pdo->query("SELECT COUNT(*) FROM consultation_payment_attempts WHERE booking_id=$bookingId")->fetchColumn();
    $before = $row();
    $stranger = new Client();
    $register($stranger, "consult-stranger-$stamp@example.com", 'ลูกค้าคนอื่น');
    foreach (['consultation-pay.php', 'consultation-pay-return.php', 'consultation-pay-status.php'] as $page) {
        $stranger->get("$page?booking=$bookingId");
        check("ลูกค้าคนอื่นเปิด $page ของเราไม่ได้ (404)", $stranger->status === 404 && !str_contains($stranger->body, (string) $stamp), (string) $stranger->status);
    }
    $stranger->get('account/consultations.php');
    check('หน้านัดของลูกค้าคนอื่นไม่มีนัดของเรา', $stranger->status === 200 && !str_contains($stranger->body, 'ทดสอบการนัดหมาย ' . $stamp));
    $token = (clone $stranger)->get('contact.php')->csrf();   // หน้าชำระเงินตอบ 404 จึงไม่มีฟอร์มให้หยิบ token
    $stranger->post("consultation-pay.php?booking=$bookingId", ['action' => 'promptpay', '_csrf' => $token], false);
    check('ลูกค้าคนอื่นสร้างรายการชำระเงินให้นัดของเราไม่ได้ (404)', $token !== '' && $stranger->status === 404 && $attempts() === 0, (string) $stranger->status);

    $rival = new Client();
    $rivalId = $register($rival, "consult-rival-$stamp@example.com", 'ผู้เชี่ยวชาญคนอื่น');
    $pdo->prepare("UPDATE users SET role='accountant' WHERE id=?")->execute([$rivalId]);
    $pdo->prepare('INSERT INTO accountant_profiles (user_id,office_name,slug,province) VALUES (?,?,?,?)')
        ->execute([$rivalId, 'สำนักงานคู่แข่ง', "consult-rival-$stamp", 'กรุงเทพมหานคร']);
    $rival->get('account/consultations.php');
    check('ผู้เชี่ยวชาญคนอื่นไม่เห็นนัดของเรา', $rival->status === 200 && !str_contains($rival->body, 'ทดสอบการนัดหมาย ' . $stamp));
    $rival->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $bookingId, 'status' => 'cancelled', 'meeting_url' => 'https://evil.example/', 'provider_note' => 'x']);
    check('ผู้เชี่ยวชาญคนอื่นยกเลิกหรือแก้นัดของเราไม่ได้', str_contains($rival->body, 'ไม่พบรายการนัดหมาย') && $row() === $before);
    $guest = new Client();
    $guest->get("consultation-pay.php?booking=$bookingId");
    check('ยังไม่ล็อกอิน เปิดหน้าชำระค่าปรึกษา → ไปหน้า login', $guest->status === 302 && str_contains((string) $guest->location, 'login.php'));
    check('ยังไม่ล็อกอิน เช็กสถานะนัดไม่ได้ (404)', $guest->get("consultation-pay-status.php?booking=$bookingId")->status === 404);

    echo "การชำระเงิน\n";
    $customer->post('consultation-pay.php?booking=' . $bookingId, ['action' => 'promptpay']);
    $customer->follow();
    $attempt = $pdo->query("SELECT * FROM consultation_payment_attempts WHERE booking_id=$bookingId ORDER BY id DESC LIMIT 1")->fetch();
    $charge = $fake('/_test/get/' . $attempt['charge_id']);
    check('สร้าง PromptPay charge ด้วยยอดและรหัสนัดถูกต้อง', $attempt && $charge
        && (int) $charge['amount'] === 39000
        && $charge['metadata']['booking_id'] === (string) $bookingId);
    $customer->get('consultation-pay-status.php?booking=' . $bookingId);
    check('สถานะ QR ที่ยังไม่ชำระตอบ pending', json_decode($customer->body, true)['status'] === 'payment_pending');
    $expert->get('account/consultations.php');
    $expert->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $bookingId, 'status' => 'cancelled']);
    check('ยกเลิกนัดไม่ได้ขณะที่ QR ยังชำระได้', $pdo->query("SELECT status FROM consultation_bookings WHERE id=$bookingId")->fetchColumn() === 'payment_pending'
        && str_contains($expert->body, 'รอให้หมดอายุก่อน'));
    (new OmiseClient(['public_key' => 'pkey_test_fake', 'secret_key' => 'skey_test_fake', 'api_base' => FAKE, 'timeout' => 5]))
        ->markAsPaid($attempt['charge_id']);
    $webhook = new Client();
    $webhook->postRaw('webhooks/omise.php', json_encode([
        'object' => 'event', 'id' => "evnt_consult_$stamp", 'key' => 'charge.complete',
        'data' => ['object' => 'charge', 'id' => $attempt['charge_id']],
    ]));
    check('webhook ยืนยันการจ่ายจริงแล้วเปลี่ยนนัดเป็นยืนยัน', $pdo->query("SELECT status FROM consultation_bookings WHERE id=$bookingId")->fetchColumn() === 'confirmed'
        && $pdo->query("SELECT status FROM consultation_payment_attempts WHERE id={$attempt['id']}")->fetchColumn() === 'successful');
    $customer->get('consultation-pay-status.php?booking=' . $bookingId);
    check('สถานะหลัง webhook ตอบยืนยันพร้อมลิงก์กลับ', json_decode($customer->body, true)['status'] === 'confirmed'
        && str_contains(json_decode($customer->body, true)['redirect'], 'account/consultations.php'));

    // webhook กับหน้าเช็กสถานะอาจได้ผลของ charge เดียวกันพร้อมกัน หรือได้คำตอบเก่ามาทีหลัง
    $apply = fn(string $chargeId, string $status) => (new ReflectionMethod(ConsultationPayments::class, 'applyCharge'))->invoke(null, [
        'id' => $chargeId, 'status' => $status, 'amount' => 39000, 'currency' => 'thb', 'paid' => $status === 'successful', 'metadata' => ['booking_id' => (string) $bookingId]]);
    $attemptStatus = fn(string $chargeId) => $pdo->query('SELECT status FROM consultation_payment_attempts WHERE charge_id=' . $pdo->quote($chargeId))->fetchColumn();
    $apply($attempt['charge_id'], 'successful');
    check('ผลสำเร็จของ charge เดิมมาซ้ำ → ไม่ถือเป็นจ่ายซ้ำ', $attemptStatus($attempt['charge_id']) === 'successful', (string) $attemptStatus($attempt['charge_id']));
    $apply($attempt['charge_id'], 'pending');
    check('คำตอบ pending ที่มาช้า → ไม่ทับผลสำเร็จ', $attemptStatus($attempt['charge_id']) === 'successful', (string) $attemptStatus($attempt['charge_id']));
    $pdo->prepare("INSERT INTO consultation_payment_attempts (booking_id,provider,charge_id,method,amount_satang) VALUES (?,'omise',?,'card',39000)")
        ->execute([$bookingId, "chrg_dup_$stamp"]);
    $apply("chrg_dup_$stamp", 'successful');
    check('จ่ายด้วย charge อื่นหลังยืนยันนัดแล้ว → ยังบันทึกเป็นจ่ายซ้ำ', $attemptStatus("chrg_dup_$stamp") === 'duplicate');

    $secondAt = $schedule->setTime(11, 0);
    $book($customer, $slug, $secondAt);
    $cardBookingId = (int) $pdo->query("SELECT id FROM consultation_bookings WHERE customer_id=$customerId AND scheduled_at=" . $pdo->quote($secondAt->format('Y-m-d H:i:00')))->fetchColumn();
    $expert->get('account/consultations.php');
    $expert->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $cardBookingId, 'status' => 'payment_pending']);
    $customer->get('consultation-pay.php?booking=' . $cardBookingId);
    $customer->post('consultation-pay.php?booking=' . $cardBookingId, ['action' => 'card', 'omiseToken' => 'tokn_test_ok']);
    $cardStatus = (string) $pdo->query("SELECT status FROM consultation_bookings WHERE id=$cardBookingId")->fetchColumn();
    check('ชำระด้วยบัตรสำเร็จแล้วยืนยันนัดทันที', $cardStatus === 'confirmed'
        && $pdo->query("SELECT status FROM consultation_payment_attempts WHERE booking_id=$cardBookingId")->fetchColumn() === 'successful'
        && str_contains((string) $customer->location, 'account/consultations.php'),
        'status=' . $cardStatus . ', redirect=' . (string) $customer->location . ', message=' . strip_tags($customer->body));

    $mockAt = $schedule->setTime(13, 0);
    $book($customer, $slug, $mockAt);
    $mockBookingId = (int) $pdo->query("SELECT id FROM consultation_bookings WHERE customer_id=$customerId AND scheduled_at=" . $pdo->quote($mockAt->format('Y-m-d H:i:00')))->fetchColumn();
    $expert->get('account/consultations.php');
    $expert->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $mockBookingId, 'status' => 'payment_pending']);
    ConsultationPayments::mockPay($mockBookingId, $customerId, 'promptpay');
    check('โหมดจำลองบันทึกการชำระและยืนยันนัดได้', $pdo->query("SELECT status FROM consultation_bookings WHERE id=$mockBookingId")->fetchColumn() === 'confirmed'
        && $pdo->query("SELECT provider FROM consultation_payment_attempts WHERE booking_id=$mockBookingId")->fetchColumn() === 'mock');

    $threeDsAt = $schedule->setTime(14, 0);
    $book($customer, $slug, $threeDsAt);
    $threeDsBookingId = (int) $pdo->query("SELECT id FROM consultation_bookings WHERE customer_id=$customerId AND scheduled_at=" . $pdo->quote($threeDsAt->format('Y-m-d H:i:00')))->fetchColumn();
    $expert->get('account/consultations.php');
    $expert->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $threeDsBookingId, 'status' => 'payment_pending']);
    $customer->get('consultation-pay.php?booking=' . $threeDsBookingId);
    $customer->post('consultation-pay.php?booking=' . $threeDsBookingId, ['action' => 'card', 'omiseToken' => 'tokn_test_3ds']);
    check('บัตรที่ต้องยืนยัน 3-D Secure ส่งลูกค้าไปยังธนาคาร', str_starts_with((string) $customer->location, FAKE . '/3ds/chrg_test_'));
    $customer->follow();
    $customer->follow();
    check('กลับจาก 3-D Secure แล้วตรวจ charge ก่อนยืนยันนัด', $pdo->query("SELECT status FROM consultation_bookings WHERE id=$threeDsBookingId")->fetchColumn() === 'confirmed'
        && str_contains((string) $customer->location, 'account/consultations.php'));

    $lostAt = $schedule->setTime(14, 30);
    $book($customer, $slug, $lostAt);
    $lostId = (int) $pdo->query("SELECT MAX(id) FROM consultation_bookings WHERE customer_id=$customerId")->fetchColumn();
    $pdo->exec("UPDATE consultation_bookings SET status='payment_pending' WHERE id=$lostId");
    $lostUrl = 'consultation-pay.php?booking=' . $lostId;
    $customer->get($lostUrl);
    foreach (['tokn_test_lost', 'tokn_test_ok'] as $token) {   // ครั้งที่สอง = กดซ้ำจากแท็บอื่น
        $customer->post($lostUrl, ['action' => 'card', 'omiseToken' => $token, '_csrf' => (clone $customer)->get('contact.php')->csrf()], false);
    }
    $customer->get($lostUrl);
    $taken = array_values(array_filter(json_decode(file_get_contents($stateFile), true)['charges'], fn($c) => $c['paid'] && ($c['metadata']['booking_id'] ?? '') === (string) $lostId));
    check('ตัดบัตรแล้วคำตอบหาย → บอกอย่าจ่ายซ้ำ ไม่มีปุ่มจ่าย และกดซ้ำไม่ตัดเงินเพิ่ม', count($taken) === 1
        && str_contains($customer->body, 'กรุณาอย่าจ่ายซ้ำ') && !str_contains($customer->body, 'consult-card-btn'), (string) count($taken));
    $lost = $taken[0];
    $fake('/_test/old/' . $lost['id']);
    proc_close(proc_open([PHP_BINARY, 'tools/cron/sync-payments.php'], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $io, dirname(__DIR__, 2), $env));
    check('ตัดบัตรผ่านแต่ระบบไม่มีบันทึก → cron ยืนยันนัดให้', $attemptStatus($lost['id']) === 'successful'
        && $pdo->query("SELECT status FROM consultation_bookings WHERE id=$lostId")->fetchColumn() === 'confirmed');

    $freedAt = $schedule->setTime(15, 0);
    $bookingsAt = fn(DateTimeImmutable $at): array => $pdo->query("SELECT status FROM consultation_bookings WHERE customer_id=$customerId AND scheduled_at=" . $pdo->quote($at->format('Y-m-d H:i:00')) . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $book($customer, $slug, $freedAt);
    $freedId = (int) $pdo->query("SELECT MAX(id) FROM consultation_bookings WHERE customer_id=$customerId")->fetchColumn();
    $expert->get('account/consultations.php');
    $expert->post('account/consultations.php', ['action' => 'booking', 'booking_id' => $freedId, 'status' => 'cancelled']);
    $book($customer, $slug, $freedAt);
    check('ยกเลิกนัดแล้ว → จองเวลาเดิมใหม่ได้', $bookingsAt($freedAt) === ['cancelled', 'requested'], implode(',', $bookingsAt($freedAt)));
    $again = $book($customer, $slug, $freedAt);
    check('เวลาที่จองใหม่แล้ว → จองซ้อนไม่ได้', str_contains($again->body, 'ทับซ้อนกับนัดอื่น') && count($bookingsAt($freedAt)) === 2);

    echo "ฟอร์มจอง: เวลาที่เต็มและข้อความที่กรอกไว้\n";
    $offerId = (int) $pdo->query("SELECT id FROM consultation_offers WHERE accountant_id=$accountantId")->fetchColumn();
    $wrong = [];
    foreach ([15, 30] as $minutes) {
        $busy = Consultations::busyTimes($offerId, $minutes);
        for ($t = $schedule->setTime(9, 0); $t < $schedule->setTime(19, 0); $t = $t->modify('+15 minutes')) {
            if (in_array($t->format('Y-m-d\TH:i'), $busy, true) === Consultations::availableAt($offerId, $t->format('Y-m-d H:i:s'), $minutes)) $wrong[] = $minutes . '@' . $t->format('H:i');
        }
    }
    check('เวลาที่ฟอร์มปิดไว้ตรงกับที่ระบบไม่รับจอง ทุกช่วงของวัน', !$wrong, implode(' ', $wrong));
    $kept = fn(Client $c) => str_contains($c->body, 'value="ทดสอบการนัดหมาย ' . $stamp) && str_contains($c->body, '>รายละเอียดสำหรับทดสอบระบบ</textarea>');
    check('เวลาเต็ม → ข้อความยังอยู่ ช่องเวลาว่างให้เลือกใหม่', $kept($again) && !str_contains($again->body, 'value="' . $freedAt->format('Y-m-d\TH:i')));
    $late = $book($customer, $slug, $schedule->setTime(18, 45));
    check('ส่งไม่ผ่านด้วยเหตุอื่น → ข้อความและเวลายังอยู่', $kept($late) && str_contains($late->body, 'value="' . $schedule->format('Y-m-d') . 'T18:45"'));
    $path = 'consultation-book.php?slug=' . rawurlencode($slug);
    $visitor = new Client();
    $visitor->get($path);
    check('หน้าจองบอกเวลาที่เต็ม แต่ไม่บอกว่าใครจอง', str_contains($visitor->body, $freedAt->format('Y-m-d\TH:i')) && !str_contains($visitor->body, 'ลูกค้าทดสอบ') && !str_contains($visitor->body, (string) $stamp . '@'));
    $book($visitor, $slug, $schedule->setTime(16, 0));
    $toLogin = str_contains((string) $visitor->location, 'login.php');
    $register($visitor, "consult-visitor-$stamp@example.com", 'ผู้มาใหม่');
    $visitor->get($path);
    check('ส่งก่อนล็อกอิน → ล็อกอินแล้วกลับมาข้อความและเวลายังอยู่', $toLogin && $kept($visitor) && str_contains($visitor->body, 'value="' . $schedule->format('Y-m-d') . 'T16:00"'));
    $book($visitor, $slug, $schedule->setTime(16, 0));
    $visitor->get($path);
    check('จองสำเร็จ → ฟอร์มครั้งต่อไปว่าง', !$kept($visitor));
} finally {
    foreach ($procs as $proc) { proc_terminate($proc); proc_close($proc); }
    dev_delete_users($testUsers);
    outbox_cleanup($mark);
    @unlink($stateFile);
}
finish();
