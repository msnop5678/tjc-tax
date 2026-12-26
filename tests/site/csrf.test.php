<?php
// ทดสอบ: ทุกหน้าใน public/ ที่รับ POST ต้องตรวจ CSRF ก่อนทำอย่างอื่น (อ่านโค้ดอย่างเดียว ไม่ใช้ฐานข้อมูลหรือเว็บเซิร์ฟเวอร์)
// รัน: php tests/site/csrf.test.php
// shortcut: ไม่จับหน้าที่แก้ข้อมูลผ่าน GET (input() อ่านได้ทั้ง GET และ POST), เพิ่มเมื่อมีหน้าแบบนั้น
declare(strict_types=1);
$root = dirname(__DIR__, 2);

// เรียกตัวเองเป็น process ย่อย เพราะ verify_csrf() จบการทำงานเมื่อ token ผิด
if (isset($argv[1])) {
    require "$root/src/helpers.php";
    $_SESSION = ['csrf' => 'good'];
    $_POST = ['missing' => [], 'wrong' => ['_csrf' => 'bad'], 'array' => ['_csrf' => ['good']], 'valid' => ['_csrf' => 'good']][$argv[1]];
    register_shutdown_function(function () { echo '|', http_response_code() ?: 'none'; });
    verify_csrf();
    exit('PASSED');
}

// รับ POST จากภายนอกที่ไม่มี session ของผู้ใช้ จึงไม่มี token
const EXEMPT = [
    'csp-report.php',       // เบราว์เซอร์ส่งรายงาน CSP
    'webhooks/omise.php',   // Opn ส่งมา: ใช้แค่ charge id แล้วถามสถานะจริงจาก Opn
];
// เรียกก่อน verify_csrf() ได้ (product-edit.php แจ้งว่าไฟล์ใหญ่เกิน ซึ่ง PHP ทิ้ง token ไปแล้ว)
const SAFE_BEFORE = ['flash', 'redirect', 'url'];

/** @return array{int, string[]} จำนวนบล็อก if (is_post()) และปัญหาที่พบ */
function csrf_scan(string $code): array
{
    $t = array_values(array_filter(PhpToken::tokenize($code), fn($x) => !$x->isIgnorable()));
    $n = count($t);
    $is = fn(int $i, string $s) => isset($t[$i]) && $t[$i]->text === $s && !$t[$i]->is([T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML]);
    $open = fn(int $i) => $is($i, '{') || $is($i, '${');
    $blocks = 0;
    $bad = [];
    $depth = 0;
    $view = false;   // หลัง layout_top.php = ส่วนแสดงผล: อ่าน $_POST เพื่อเติมค่าเดิมในฟอร์มได้
    for ($i = 0; $i < $n; $i++) {
        if ($open($i)) $depth++;
        if ($is($i, '}')) $depth--;
        if ($depth === 0 && $is($i, "'/src/views/layout_top.php'")) $view = true;
        // หน้าแอดมิน: requireAdmin() ตรวจ CSRF ให้ทุก POST หลังจากบรรทัดนี้
        if ($depth === 0 && $is($i, 'Auth') && $is($i + 1, '::') && $is($i + 2, 'requireAdmin') && ($is($i - 1, '=') || $is($i - 1, ';'))) break;

        if ($t[$i]->is(T_IF)) {
            $hasPost = false;
            for ($j = $i + 1, $p = 0; $j < $n; $j++) {
                if ($is($j, '(')) $p++;
                if ($is($j, ')') && --$p === 0) break;
                if ($is($j, 'is_post') && !$is($j - 1, '!')) $hasPost = true;
            }
            if ($hasPost && $is($j + 1, '{')) {
                $blocks++;
                $ok = null;
                for ($k = $j + 1, $d = 0; $k < $n; $k++) {
                    if ($open($k)) $d++;
                    if ($is($k, '}') && --$d === 0) break;
                    if ($ok !== null || !$is($k + 1, '(') || !$t[$k]->is([T_STRING, T_VARIABLE, T_NAME_FULLY_QUALIFIED])) continue;
                    if ($is($k, 'verify_csrf')) $ok = $d === 1 && ($is($k - 1, '{') || $is($k - 1, ';') || $is($k - 1, '}'));
                    elseif (!in_array($t[$k]->text, SAFE_BEFORE, true)) $ok = false;
                }
                if (!$ok) $bad[] = "บรรทัด {$t[$i]->line}: ไม่ได้เรียก verify_csrf() เป็นอย่างแรก";
                $i = $k;
                continue;
            }
        }
        if ($view && $is($i, '$_POST')) continue;
        if (in_array($t[$i]->text, ['is_post', '$_POST', '$_REQUEST', '$_FILES', "'REQUEST_METHOD'", "'php://input'"], true)) {
            $bad[] = "บรรทัด {$t[$i]->line}: ใช้ {$t[$i]->text} นอกบล็อก if (is_post()) { verify_csrf(); ... }";
        }
    }
    return [$blocks, $bad];
}

$pass = $fail = 0;
$check = function (string $name, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    $ok ? $pass++ : $fail++;
    echo $ok ? "  ✓ $name\n" : "  ✗ $name $detail\n";
};

echo "ตัวตรวจแยกโค้ดถูกและผิดได้\n";
foreach ([
    'ตรวจเป็นอย่างแรก'               => [true, 'if (is_post()) { verify_csrf(); save(); }'],
    'หน้าแอดมินใช้ requireAdmin'      => [true, '$me = Auth::requireAdmin("x"); if (is_post()) { save(); }'],
    'ไม่ตรวจเลย'                     => [false, 'if (is_post()) { save(); }'],
    'มีแค่ในคอมเมนต์'                => [false, 'if (is_post()) { /* verify_csrf(); */ save(); }'],
    'ตรวจหลังบันทึก'                 => [false, 'if (is_post()) { save(); verify_csrf(); }'],
    'ตรวจเฉพาะบางเงื่อนไข'           => [false, 'if (is_post()) { if ($x) verify_csrf(); save(); }'],
    'บล็อกที่สองไม่ตรวจ'             => [false, 'if (is_post()) { verify_csrf(); } if (is_post()) { save(); }'],
    'requireAdmin อยู่หลัง POST'     => [false, 'if (is_post()) { save(); } $me = Auth::requireAdmin();'],
    'เติมค่าเดิมในฟอร์ม'              => [true, 'require APP_ROOT . \'/src/views/layout_top.php\'; echo !empty($_POST["accept"]);'],
    'is_post หลัง layout_top ไม่ตรวจ' => [false, 'require APP_ROOT . \'/src/views/layout_top.php\'; if (is_post()) { save(); }'],
    'อ่าน $_POST โดยไม่มี is_post'   => [false, 'if (!empty($_POST)) { save(); }'],
] as $name => [$good, $code]) {
    $check($name, (csrf_scan("<?php $code")[1] === []) === $good);
}

echo "verify_csrf()\n";
foreach (['missing' => 'ไม่มี token', 'wrong' => 'token ผิด', 'array' => 'token เป็น array', 'valid' => 'token ถูก'] as $case => $name) {
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " $case");
    $ok = $case === 'valid' ? $out === 'PASSED|none' : str_ends_with($out, '|403') && !str_contains($out, 'PASSED');
    $check($name . ($case === 'valid' ? ' → ผ่าน' : ' → 403 และหยุดทำงาน'), $ok, $out);
}

echo "Auth::requireAdmin()\n";
$auth = (string) file_get_contents("$root/src/Auth.php");
$body = preg_match('/function requireAdmin\(.*?\n    \}/s', $auth, $m) ? $m[0] : '';
[$blocks, $bad] = csrf_scan("<?php $body");
$check('ตรวจ CSRF ให้ทุก POST ของหน้าแอดมิน', $blocks === 1 && !$bad, implode(', ', $bad));

echo "ทุกหน้าใน public/\n";
$pages = 0;
$total = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/public", FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== 'php') continue;
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen("$root/public/")));
    if (in_array($rel, EXEMPT, true)) continue;
    [$blocks, $bad] = csrf_scan((string) file_get_contents($f->getPathname()));
    $pages++;
    $total += $blocks;
    if ($bad) $check($rel, false, implode(', ', $bad));
}
$check("สแกน $pages หน้า พบบล็อก POST $total จุดนอกหลังบ้าน", $total > 0);

echo "\n$pass ผ่าน, $fail ไม่ผ่าน\n";
exit($fail ? 1 : 0);
