<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim($GLOBALS['config']['base_url'], '/') . '/' . ltrim($path, '/');
}

/** URL เต็ม (มีโดเมน) สำหรับใส่ในอีเมล */
function abs_url(string $path = ''): string
{
    return rtrim($GLOBALS['config']['site_url'], '/') . url($path);
}

function arrow_icon(): string
{
    return '<svg class="arrow-ico" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
}

function asset(string $path): string
{
    $file = APP_ROOT . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 0;   // กัน cache เวลาแก้ไฟล์
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

/** แท็ก <link> ของ CSS ทั้งเว็บ — ลำดับมีผล: ไฟล์หลังทับไฟล์ก่อนหน้า ห้ามสลับ */
function stylesheets(): string
{
    $out = '';
    foreach (['base', 'home', 'calculator', 'directory', 'shop', 'consultations', 'dashboard', 'account', 'admin'] as $name) {
        $out .= '<link rel="stylesheet" href="' . e(asset("css/$name.css")) . '">' . "\n";
    }
    return $out;
}

/** รูปโปรไฟล์ (หรืออักษรแรกของชื่อถ้ายังไม่มีรูป) — $class กำหนดขนาด/รูปทรงจาก CSS */
function avatar_html(array $user, string $class = 'avatar'): string
{
    $name = (string) ($user['display_name'] ?? '');
    if (!empty($user['avatar_url'])) {
        return '<span class="' . e($class) . ' has-img" aria-hidden="true"><img src="' . e(url((string) $user['avatar_url'])) . '" alt="" loading="lazy"></span>';
    }
    return '<span class="' . e($class) . '" aria-hidden="true">' . e(mb_substr($name, 0, 1)) . '</span>';
}

/** เฉพาะรูปสินค้าที่ไฟล์มีอยู่จริง — รูปไม่อยู่ใน Git อาจหายจากเครื่องที่ใช้ฐานข้อมูลร่วมกัน */
function existing_images(array $images): array
{
    return array_values(array_filter($images, fn($i) => is_file(APP_ROOT . '/public/' . $i['url'])));
}

/** รูปชั่วคราวของสินค้าที่ยังไม่มีรูป — shortcut: พึ่งเว็บภายนอก placehold.co, เปลี่ยนเป็นไฟล์ใน assets/img เมื่อมีรูปจริง */
function product_placeholder_html(array $product, string $size): string
{
    $ext = strtoupper($product['file_types'] ?: 'FILE');
    return '<img src="' . e('https://placehold.co/' . $size . '/ccecff/087fc4?text=' . rawurlencode($ext)) . '" alt="' . e($ext) . '" loading="lazy">';
}

function json_for_script(mixed $data): string
{
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
}

function redirect(string $to): never
{
    // URL ภายนอก (เช่นหน้า 3-D Secure ของธนาคาร) ส่งต่อตามเดิม — ห้ามส่งค่าที่ผู้ใช้กรอกมาตรงนี้
    $external = preg_match('#^https?://#i', $to) === 1;
    $loc = $external || str_starts_with($to, '/') ? $to : url($to);
    // ฟอร์มที่ส่งแบบไม่โหลดหน้า (site.js) → ตอบ JSON: ข้อความแจ้งเตือน + หน้าที่ต้องดึงเนื้อหาใหม่มาแทน
    if (wants_json() && is_post()) {
        $fl = take_flash();
        $types = array_column($fl, 'type');
        $type = in_array('error', $types, true) ? 'error' : ($types ? end($types) : 'success');
        json_reply(['ok' => $type !== 'error', 'type' => $type, 'message' => implode(' · ', array_column($fl, 'message')), 'redirect' => $loc]);
    }
    header('Location: ' . $loc);
    exit;
}

/** รับเฉพาะ path ภายในเว็บเรา กัน open redirect */
function safe_next(?string $next, string $default = ''): string
{
    $base = rtrim($GLOBALS['config']['base_url'], '/') . '/';
    if ($next && str_starts_with($next, $base) && !str_starts_with($next, '//') && !preg_match('/[\x00-\x1f\\\\]/', $next)) {   // เบราว์เซอร์ตัด Tab ทิ้ง: "/<Tab>/evil" กลายเป็น "//evil"
        return $next;
    }
    return url($default);
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('แบบฟอร์มหมดอายุ กรุณากลับไปรีเฟรชหน้าแล้วลองใหม่');
    }
}

/**
 * เข้าผ่าน https หรือไม่ — รวมกรณีอยู่หลัง proxy / Cloudflare / load balancer ที่ส่ง X-Forwarded-Proto หรือ CF-Visitor มา
 * (header เหล่านี้ปลอมได้ จึงใช้แค่กับเรื่องที่ปลอมแล้วไม่ได้ประโยชน์: ตั้งคุกกี้ Secure, HSTS, redirect)
 */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0])) === 'https') return true;
    return str_contains((string) ($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"');
}

/** nonce ของ Content-Security-Policy (1 ค่าต่อ 1 request) — ใส่ใน <script> ที่เขียนในหน้า */
function csp_nonce(): string
{
    static $n = null;
    return $n ??= rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
}

function nonce_attr(): string
{
    return ' nonce="' . csp_nonce() . '"';
}

/**
 * Content-Security-Policy: สคริปต์ต้องมาจากเว็บเรา / มี nonce / มาจากผู้ให้บริการที่อนุญาตเท่านั้น
 * → ถ้ามีช่องโหว่ XSS สคริปต์ที่ผู้ไม่หวังดีฝังเข้ามาจะไม่ทำงาน
 * style ยังอนุญาต inline (หน้าเว็บใช้ style="" หลายจุด และความเสี่ยงต่ำกว่าสคริปต์มาก)
 */
function csp_header(array $cfg): string
{
    $origin = function (?string $url): string {
        $p = parse_url((string) $url);
        return isset($p['scheme'], $p['host']) ? $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') : '';
    };
    $opnJs = $origin($cfg['payment']['omise']['js_url'] ?? '');   // หน้าต่างกรอกบัตร (OmiseCard) เป็น iframe จาก cdn.omise.co
    $ga = ($cfg['analytics']['ga_id'] ?? '') !== '';
    $src = [
        'default-src'     => ["'self'"],
        'script-src'      => ["'self'", "'nonce-" . csp_nonce() . "'", $opnJs, $ga ? 'https://www.googletagmanager.com' : ''],
        'style-src'       => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
        'font-src'        => ["'self'", 'https://fonts.gstatic.com', 'data:'],
        'img-src'         => ["'self'", 'data:', 'blob:', 'https:'],    // QR พร้อมเพย์จาก Opn, รูปของ GA, blob: = ดูรูปโปรไฟล์ก่อนอัปโหลด
        'connect-src'     => ["'self'", $ga ? 'https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com' : ''],
        'frame-src'       => [$opnJs ?: "'none'"],
        'frame-ancestors' => ["'self'"],
        'object-src'      => ["'none'"],
        'base-uri'        => ["'self'"],
        // ไม่จำกัด form-action: หลังจ่ายด้วยบัตรต้อง redirect ไปหน้า 3-D Secure ของธนาคาร (หลายโดเมน)
    ];
    $out = [];
    foreach ($src as $k => $v) $out[] = $k . ' ' . implode(' ', array_filter($v));
    if (!empty($cfg['force_https'])) $out[] = 'upgrade-insecure-requests';
    $out[] = 'report-uri ' . rtrim((string) $cfg['base_url'], '/') . '/csp-report.php';   // ดูได้ที่ storage/logs/csp-YYYY-MM.log
    return implode('; ', $out);
}

/** ฟอร์ม data-ajax ใน site.js ส่ง Accept: application/json → ตอบเป็น JSON แทนการ redirect */
function wants_json(): bool
{
    return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

function json_reply(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function str_limit(string $s, int $max): string
{
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
}

/** หัวข้อในฟอร์มติดต่อเรา (ใช้ทั้ง contact.php และ admin/messages.php) */
function contact_topics(): array
{
    return [
        'general' => 'สอบถามทั่วไป',
        'order'   => 'คำสั่งซื้อ / ดาวน์โหลดไฟล์',
        'refund'  => 'ขอคืนเงิน',
        'seller'  => 'การขายไฟล์ / รับเงิน',
        'listing' => 'ลงโปรไฟล์สำนักงานบัญชี',
        'privacy' => 'ข้อมูลส่วนบุคคล (PDPA)',
        'report'  => 'แจ้งปัญหา / รายงานเนื้อหาไม่เหมาะสม',
    ];
}

function not_found(): never
{
    error_page(404);
}

/** หน้า error สุภาพ (404 = ไม่พบ, 500 = ระบบขัดข้อง) */
function error_page(int $code): never
{
    http_response_code($code);
    $noindex = true;
    require APP_ROOT . '/src/views/error_page.php';
    exit;
}

function stars(float $rating): string
{
    $full = (int) round($rating);
    return str_repeat('★', $full) . str_repeat('☆', 5 - $full);
}

function thai_date(string $datetime): string
{
    $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $t = strtotime($datetime);
    return (int) date('j', $t) . ' ' . $m[(int) date('n', $t)] . ' ' . ((int) date('Y', $t) + 543);
}

function thai_provinces(): array
{
    return [
        'กรุงเทพมหานคร', 'กระบี่', 'กาญจนบุรี', 'กาฬสินธุ์', 'กำแพงเพชร', 'ขอนแก่น', 'จันทบุรี', 'ฉะเชิงเทรา',
        'ชลบุรี', 'ชัยนาท', 'ชัยภูมิ', 'ชุมพร', 'เชียงราย', 'เชียงใหม่', 'ตรัง', 'ตราด', 'ตาก', 'นครนายก',
        'นครปฐม', 'นครพนม', 'นครราชสีมา', 'นครศรีธรรมราช', 'นครสวรรค์', 'นนทบุรี', 'นราธิวาส', 'น่าน',
        'บึงกาฬ', 'บุรีรัมย์', 'ปทุมธานี', 'ประจวบคีรีขันธ์', 'ปราจีนบุรี', 'ปัตตานี', 'พระนครศรีอยุธยา',
        'พะเยา', 'พังงา', 'พัทลุง', 'พิจิตร', 'พิษณุโลก', 'เพชรบุรี', 'เพชรบูรณ์', 'แพร่', 'ภูเก็ต',
        'มหาสารคาม', 'มุกดาหาร', 'แม่ฮ่องสอน', 'ยโสธร', 'ยะลา', 'ร้อยเอ็ด', 'ระนอง', 'ระยอง', 'ราชบุรี',
        'ลพบุรี', 'ลำปาง', 'ลำพูน', 'เลย', 'ศรีสะเกษ', 'สกลนคร', 'สงขลา', 'สตูล', 'สมุทรปราการ',
        'สมุทรสงคราม', 'สมุทรสาคร', 'สระแก้ว', 'สระบุรี', 'สิงห์บุรี', 'สุโขทัย', 'สุพรรณบุรี',
        'สุราษฎร์ธานี', 'สุรินทร์', 'หนองคาย', 'หนองบัวลำภู', 'อ่างทอง', 'อำนาจเจริญ', 'อุดรธานี',
        'อุตรดิตถ์', 'อุทัยธานี', 'อุบลราชธานี',
    ];
}
