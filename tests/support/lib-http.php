<?php
// ตัวช่วยทดสอบผ่าน HTTP จริง (Apache ต้องเปิดอยู่)
declare(strict_types=1);

if (!defined('BASE')) define('BASE', 'http://localhost/');
$GLOBALS['passed'] = 0;
$GLOBALS['failed'] = 0;

// ระหว่างทดสอบ บังคับเว็บให้เก็บอีเมลเป็นไฟล์ (config.php อ่านไฟล์นี้) แม้ local.php ตั้งส่งจริงไว้
$testFlag = __DIR__ . '/../../storage/testing.flag';
touch($testFlag);
register_shutdown_function(static fn () => @unlink($testFlag));

final class Client
{
    private string $jar;
    public string $body = '';
    public string $headers = '';
    public int $status = 0;
    public ?string $location = null;

    public function __construct() { $this->jar = tempnam(sys_get_temp_dir(), 'jar'); }

    public function get(string $path): self { return $this->req('GET', $path); }

    public function post(string $path, array $data, bool $withCsrf = true): self
    {
        if ($withCsrf) $data['_csrf'] = $this->csrf();
        return $this->req('POST', $path, http_build_query($data));
    }

    /** POST แบบฟอร์ม data-ajax ของ site.js (Accept: application/json) → body เป็น JSON */
    public function postJson(string $path, array $data): ?array
    {
        $data['_csrf'] = $this->csrf();
        $this->req('POST', $path, http_build_query($data), ['Accept: application/json']);
        return json_decode($this->body, true);
    }

    /** POST ข้อมูลดิบ (เช่น JSON ของ webhook) */
    public function postRaw(string $path, string $body): self
    {
        return $this->req('POST', $path, $body);
    }

    /** multipart: $files = ['field' => '/path'] หรือ ['images[0]' => '/path'] */
    public function postMultipart(string $path, array $data, array $files): self
    {
        $data['_csrf'] = $this->csrf();
        $flat = [];
        $walk = function ($prefix, $v) use (&$walk, &$flat) {
            if (is_array($v)) { foreach ($v as $k => $vv) $walk($prefix . '[' . $k . ']', $vv); }
            else $flat[$prefix] = (string) $v;
        };
        foreach ($data as $k => $v) $walk($k, $v);
        foreach ($files as $field => [$p, $name]) $flat[$field] = new CURLFile($p, 'application/octet-stream', $name);
        return $this->req('POST', $path, $flat);
    }

    public function csrf(): string
    {
        preg_match('/name="_csrf" value="([a-f0-9]+)"/', $this->body, $m);
        return $m[1] ?? '';
    }

    public function header(string $name): ?string
    {
        return preg_match('/^' . preg_quote($name, '/') . ':\s*(.+)$/mi', $this->headers, $m) ? trim($m[1]) : null;
    }

    private function req(string $method, string $path, string|array|null $data = null, array $headers = []): self
    {
        $ch = curl_init(str_starts_with($path, 'http') ? $path : BASE . ltrim($path, '/'));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
        ]);
        if ($headers) curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
        $raw = curl_exec($ch);
        $this->status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $this->headers = substr($raw, 0, $hs);
        $this->body = substr($raw, $hs);
        $this->location = $this->header('Location');
        return $this;
    }

    public function follow(): self
    {
        if (!$this->location) return $this;
        if (preg_match('#^https?://#', $this->location)) return $this->get($this->location);
        $p = parse_url(BASE);
        return $this->get($p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . $this->location);
    }
}

function check(string $name, bool $ok, string $detail = ''): void
{
    if ($ok) { $GLOBALS['passed']++; echo "  ✓ $name\n"; }
    else { $GLOBALS['failed']++; echo "  ✗ $name" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

function noPhpErrors(Client $c): bool
{
    return !preg_match('/(Warning|Fatal error|Deprecated|Notice|Uncaught)\b.*?(on line|in [A-Z]:)/s', $c->body);
}

/** env สำหรับเซิร์ฟเวอร์ที่ชุดทดสอบเปิดเอง: หยุดถ้าพอร์ตไม่ว่าง (ไม่งั้นจะไปทดสอบเว็บอื่นที่เปิดค้าง) และส่ง DB_* ต่อให้ใช้ฐานข้อมูลเดียวกับชุดทดสอบ */
function test_server_env(int ...$ports): array
{
    foreach ($ports as $port) {
        if (!@fsockopen('127.0.0.1', $port, $no, $msg, 0.5)) continue;
        echo "  ✗ พอร์ต $port ไม่ว่าง ให้ปิดเว็บหรือโปรแกรมที่ใช้พอร์ตนี้ก่อน แล้วรันใหม่ (ยังไม่ได้ทดสอบอะไร)\n";
        exit(1);
    }
    $env = ['TEMP' => sys_get_temp_dir(), 'TMP' => sys_get_temp_dir()];
    foreach (['SystemRoot', 'PATH', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $k) {
        if (getenv($k) !== false) $env[$k] = getenv($k);
    }
    return $env;
}

/** จำ id อีเมลล่าสุดตอนเริ่มทดสอบ แล้วลบอีเมลที่เกิดระหว่างทดสอบตอนจบ */
function outbox_mark(): int
{
    return (int) Database::pdo()->query('SELECT COALESCE(MAX(id), 0) FROM email_outbox')->fetchColumn();
}

function outbox_cleanup(int $sinceId): void
{
    $pdo = Database::pdo();
    foreach ($pdo->query("SELECT id, template FROM email_outbox WHERE id > $sinceId")->fetchAll() as $row) {
        @unlink(APP_ROOT . '/storage/mail/' . sprintf('%06d', $row['id']) . '-' . $row['template'] . '.eml');
    }
    $pdo->exec("DELETE FROM email_outbox WHERE id > $sinceId");
}

/** เลขบัตรประชาชนสมมติ (ขึ้นต้น 9, ผ่าน checksum) */
function test_national_id(): string
{
    $id = '9' . str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
    $sum = 0;
    for ($i = 0; $i < 12; $i++) $sum += (int) $id[$i] * (13 - $i);
    return $id . ((11 - $sum % 11) % 10);
}

/** ทำให้ผู้ใช้เป็นนักบัญชีที่ยืนยันตัวตนแล้ว (= กรอกฟอร์มผู้ให้บริการ) โดยไม่ผ่านหน้าเว็บ */
function test_make_provider(int $userId, string $work = 'freelance'): void
{
    $addr = Database::pdo()->query("SELECT * FROM th_addresses WHERE postcode = '10110' LIMIT 1")->fetch();
    $pos = (int) Database::pdo()->query('SELECT id FROM positions ORDER BY sort LIMIT 1')->fetchColumn();
    Providers::save($userId, [
        'title' => 'นาย', 'first_name' => 'ทดสอบ', 'last_name' => 'ระบบ', 'national_id' => test_national_id(),
        'address_line' => '1/1 ถนนทดสอบ', 'subdistrict' => $addr['subdistrict'], 'district' => $addr['district'],
        'province' => $addr['province'], 'postcode' => $addr['postcode'], 'work_type' => $work,
    ], [$pos]);
}

/** จำลองการกดลิงก์ยืนยันอีเมล (ต้องยืนยันก่อนเข้าฟอร์มผู้ให้บริการ) */
function test_verify_email(string $email): void
{
    Database::pdo()->prepare('UPDATE users SET email_verified_at = NOW() WHERE email = ?')->execute([mb_strtolower($email)]);
}

/** รหัส 6 หลักล่าสุดที่ส่งไปที่อีเมลนี้ (mail driver = log → storage/mail/*.eml; หัวเรื่องมีรหัส) แล้วลบไฟล์ทิ้ง */
function test_mail_code(string $email): string
{
    $files = array_filter(glob(APP_ROOT . '/storage/mail/*-login_code.eml') ?: [], function ($f) use ($email) {
        $s = (string) file_get_contents($f);
        return str_contains($s, "To: $email") || str_contains($s, "<$email>");
    });
    usort($files, fn($x, $y) => filemtime($y) <=> filemtime($x) ?: strcmp($y, $x));
    $code = '';
    if ($files && preg_match('/^Subject: (.+)$/m', (string) file_get_contents($files[0]), $m) && preg_match('/\b(\d{6})\b/', iconv_mime_decode(trim($m[1]), 0, 'UTF-8'), $d)) $code = $d[1];
    foreach ($files as $f) @unlink($f);
    return $code;
}

/** สมัครสมาชิกให้จบ: ส่งฟอร์ม → (ถ้าผ่าน) กรอกรหัสจากอีเมล — ผลลัพธ์ของ $c เหมือนสมัครเสร็จ (302 ไปหน้าถัดไป) */
function test_register(Client $c, array $data): Client
{
    if (!str_contains($c->body, 'name="display_name"')) $c->get('register.php');
    $c->post('register.php', $data);
    if ($c->status !== 302 || !str_contains((string) $c->location, 'step=code')) return $c;
    $c->follow();
    $c->post('register.php?step=code', ['code' => test_mail_code(mb_strtolower((string) $data['email']))]);
    // สมัครเสร็จระบบพาไปหน้าเข้าสู่ระบบ → ล็อกอินต่อให้เลยเพื่อให้ชุดทดสอบเดิมทำงานเหมือนเดิม
    if ($c->status !== 302 || !str_contains((string) $c->location, 'login.php')) return $c;
    parse_str((string) parse_url((string) $c->location, PHP_URL_QUERY), $q);
    $c->follow();
    return $c->post('login.php', ['email' => $data['email'], 'password' => $data['password'], 'next' => $q['next'] ?? '']);
}

function finish(): never
{
    echo "\n{$GLOBALS['passed']} ผ่าน, {$GLOBALS['failed']} ไม่ผ่าน\n";
    exit($GLOBALS['failed'] ? 1 : 0);
}
