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

function asset(string $path): string
{
    $file = APP_ROOT . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 0;   // กัน cache เวลาแก้ไฟล์
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function json_for_script(mixed $data): string
{
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
}

function redirect(string $to): never
{
    // URL ภายนอก (เช่นหน้า 3-D Secure ของธนาคาร) ส่งต่อตามเดิม — ห้ามส่งค่าที่ผู้ใช้กรอกมาตรงนี้
    $external = preg_match('#^https?://#i', $to) === 1;
    header('Location: ' . ($external || str_starts_with($to, '/') ? $to : url($to)));
    exit;
}

/** รับเฉพาะ path ภายในเว็บเรา กัน open redirect */
function safe_next(?string $next, string $default = ''): string
{
    $base = rtrim($GLOBALS['config']['base_url'], '/') . '/';
    if ($next && str_starts_with($next, $base) && !str_starts_with($next, '//') && !preg_match('/[\r\n\\\\]/', $next)) {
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
