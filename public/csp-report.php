<?php
declare(strict_types=1);
// รับรายงานจากเบราว์เซอร์เมื่อ Content-Security-Policy บล็อกอะไรบางอย่าง → storage/logs/csp-YYYY-MM.log
// ใช้ดูว่ามีส่วนไหนของเว็บพัง (หลังแก้โค้ด/เพิ่มบริการภายนอก) หรือมีคนพยายามฝังสคริปต์
const NO_SESSION = true;
require __DIR__ . '/../src/bootstrap.php';

http_response_code(204);
if (!is_post()) exit;
$raw = (string) file_get_contents('php://input', false, null, 0, 10000);
$j = json_decode($raw, true);
$r = $j['csp-report'] ?? null;
if (!is_array($r)) exit;

$dir = ErrorAlert::dir();
if (!is_dir($dir)) @mkdir($dir, 0750, true);
$file = "$dir/csp-" . date('Y-m') . '.log';
if (is_file($file) && filesize($file) > 5 * 1024 * 1024) exit;   // กันไฟล์โตไม่จำกัดถ้าถูกยิงรายงานปลอม
$keep = ['document-uri', 'violated-directive', 'effective-directive', 'blocked-uri', 'source-file', 'line-number', 'script-sample'];
$row = ['time' => date('Y-m-d H:i:s'), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '-'];
foreach ($keep as $k) if (isset($r[$k])) $row[$k] = mb_substr((string) $r[$k], 0, 300);
@file_put_contents($file, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
