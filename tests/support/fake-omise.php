<?php
// เซิร์ฟเวอร์ Opn Payments ปลอม สำหรับทดสอบ (router ของ php -S)
// รูปแบบข้อมูลเลียนแบบ Opn API: object, id, amount (สตางค์), status, paid, source.scannable_code, authorize_uri
declare(strict_types=1);

$stateFile = getenv('FAKE_OMISE_STATE') ?: sys_get_temp_dir() . '/fake-omise.json';
$self = 'http://' . $_SERVER['HTTP_HOST'];
$fp = fopen($stateFile, 'c+');
flock($fp, LOCK_EX);
$state = json_decode(stream_get_contents($fp) ?: '{}', true) ?: ['charges' => [], 'sources' => [], 'log' => []];
$save = function () use (&$state, $fp) { ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($state)); fflush($fp); };
$json = function (int $code, array $body) use ($save) { $save(); http_response_code($code); header('Content-Type: application/json'); echo json_encode($body); exit; };
$err = fn(int $code, string $c, string $m) => $json($code, ['object' => 'error', 'code' => $c, 'message' => $m]);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$key = $_SERVER['PHP_AUTH_USER'] ?? '';
$state['log'][] = "$method $path key=" . substr($key, 0, 10) . ' v=' . ($_SERVER['HTTP_OMISE_VERSION'] ?? '-');

// ---- หน้าที่ลูกค้าเห็น (ไม่ต้องใช้คีย์) ----
if (preg_match('#^/qr/(\w+)\.svg$#', $path)) {
    $save(); header('Content-Type: image/svg+xml');
    exit('<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200"><rect width="200" height="200" fill="#000"/></svg>');
}
if (preg_match('#^/3ds/(chrg_\w+)$#', $path, $m)) {           // หน้า OTP ธนาคารจำลอง
    $c = &$state['charges'][$m[1]];
    if (($_GET['result'] ?? '') === 'fail') { $c['status'] = 'failed'; $c['failure_code'] = 'failed_3ds'; $c['failure_message'] = 'authentication failed'; }
    else { $c['status'] = 'successful'; $c['paid'] = true; }
    $save(); header('Location: ' . $c['return_uri']); exit;
}
// ---- คำสั่งพิเศษสำหรับชุดทดสอบ ----
if (preg_match('#^/_test/(tamper|expire|old|get)/(chrg_\w+)$#', $path, $m)) {
    $c = &$state['charges'][$m[2]];
    if ($m[1] === 'tamper') $c['amount'] = (int) $_GET['amount'];
    if ($m[1] === 'expire') { $c['status'] = 'expired'; $c['expires_at'] = gmdate('Y-m-d\TH:i:s\Z', time() - 60); }
    if ($m[1] === 'old') $c['created_at'] = gmdate('Y-m-d\TH:i:s\Z', time() - 600);
    $json(200, $c);
}
if ($path === '/_test/down') { $state['down'] = !empty($_GET['on']); $json(200, []); }   // จำลอง Opn ล่ม
if ($path === '/_test/log') $json(200, $state['log']);

// ---- API (ต้องมีคีย์) ----
if (!empty($state['down'])) $err(503, 'service_unavailable', 'temporarily down');
$isPublic = str_starts_with($key, 'pkey_test_');
$isSecret = str_starts_with($key, 'skey_test_');
if (!$isPublic && !$isSecret) $err(401, 'authentication_failure', 'authentication failed');

if ($method === 'POST' && $path === '/sources') {
    if (!$isPublic && !$isSecret) $err(401, 'authentication_failure', 'authentication failed');
    $id = 'src_test_' . bin2hex(random_bytes(6));
    $state['sources'][$id] = ['object' => 'source', 'id' => $id, 'type' => $_POST['type'], 'amount' => (int) $_POST['amount'], 'currency' => $_POST['currency'],
        'scannable_code' => ['type' => 'qr', 'image' => ['download_uri' => "$self/qr/$id.svg"]]];
    $json(200, $state['sources'][$id]);
}
if (!$isSecret) $err(401, 'authentication_failure', 'secret key required');

if ($method === 'POST' && $path === '/charges') {
    $amount = (int) ($_POST['amount'] ?? 0);
    if ($amount < 2000) $err(400, 'invalid_charge', 'amount must be at least 2000');
    $id = 'chrg_test_' . bin2hex(random_bytes(6));
    $c = ['object' => 'charge', 'id' => $id, 'amount' => $amount, 'currency' => $_POST['currency'] ?? 'thb', 'status' => 'pending', 'paid' => false,
        'metadata' => $_POST['metadata'] ?? [], 'description' => $_POST['description'] ?? '', 'return_uri' => $_POST['return_uri'] ?? '',
        'authorize_uri' => null, 'failure_code' => null, 'failure_message' => null, 'source' => null, 'card' => null, 'expires_at' => null, 'created_at' => gmdate('Y-m-d\TH:i:s\Z')];
    if (!empty($_POST['source'])) {
        $src = $state['sources'][$_POST['source']] ?? $err(404, 'not_found', 'source not found');
        if ($src['amount'] !== $amount) $err(400, 'invalid_charge', 'amount mismatch with source');
        $c['source'] = $src;
        $c['expires_at'] = $_POST['expires_at'] ?? gmdate('Y-m-d\TH:i:s\Z', time() + 24 * 3600);
    } elseif (!empty($_POST['card'])) {
        $tok = $_POST['card'];
        $c['card'] = ['brand' => 'Visa', 'last_digits' => '4242'];
        if ($tok === 'tokn_test_ok') { $c['status'] = 'successful'; $c['paid'] = true; }
        elseif ($tok === 'tokn_test_3ds') { $c['authorize_uri'] = "$self/3ds/$id"; }
        elseif ($tok === 'tokn_test_declined') { $c['status'] = 'failed'; $c['failure_code'] = 'insufficient_fund'; $c['failure_message'] = 'insufficient funds in the account'; }
        elseif ($tok === 'tokn_test_lost') {   // ตัดเงินแล้ว แต่คำตอบไม่ถึงเว็บ
            $state['charges'][$id] = ['status' => 'successful', 'paid' => true] + $c;
            $save(); http_response_code(502); exit('bad gateway');
        }
        elseif ($tok === 'tokn_test_500') { $err(500, 'internal_error', 'temporary failure'); }
        else $err(404, 'not_found', 'token was not found');
    } else {
        $err(400, 'invalid_charge', 'card or source is required');
    }
    $state['charges'][$id] = $c;
    $json(200, $c);
}
if ($method === 'GET' && $path === '/charges') {
    $all = array_values(array_filter(array_reverse($state['charges']), fn($c) => strtotime($c['created_at']) >= strtotime($_GET['from'] ?? '1970-01-01')));
    $limit = (int) ($_GET['limit'] ?? 20);
    $json(200, ['object' => 'list', 'limit' => $limit, 'offset' => (int) ($_GET['offset'] ?? 0), 'total' => count($all), 'data' => array_slice($all, (int) ($_GET['offset'] ?? 0), $limit)]);
}
if ($method === 'GET' && preg_match('#^/charges/(chrg_\w+)$#', $path, $m)) {
    $json(200, $state['charges'][$m[1]] ?? $err(404, 'not_found', 'charge was not found'));
}
if ($method === 'POST' && preg_match('#^/charges/(chrg_\w+)/mark_as_paid$#', $path, $m)) {
    if (!isset($state['charges'][$m[1]])) $err(404, 'not_found', 'charge was not found');
    $state['charges'][$m[1]]['status'] = 'successful';
    $state['charges'][$m[1]]['paid'] = true;
    $json(200, $state['charges'][$m[1]]);
}
$err(404, 'not_found', "no route $method $path");
