<?php
// สร้างรูป Open Graph เริ่มต้น (1200x630) ไว้ที่ public/assets/img/og-default.png
// ใช้: php tools/setup/make-og-image.php   (ต้องมีฟอนต์ Leelawadee UI ของ Windows หรือส่ง path ฟอนต์ไทยเป็น argument)
declare(strict_types=1);
$cfg   = require __DIR__ . '/../../config/config.php';
$bold  = $argv[1] ?? 'C:/Windows/Fonts/LeelaUIb.ttf';
$reg   = $argv[2] ?? 'C:/Windows/Fonts/LeelawUI.ttf';
$out   = __DIR__ . '/../../public/assets/img/og-default.png';
@mkdir(dirname($out), 0775, true);

$W = 1200; $H = 630;
$im = imagecreatetruecolor($W, $H);
imageantialias($im, true);
$hex = fn(string $h) => imagecolorallocate($im, ...sscanf($h, '#%02x%02x%02x'));
$bg = $hex('#faf7f2'); $gold = $hex('#b88e2f'); $goldDk = $hex('#9a7624'); $text = $hex('#3a3a3a'); $muted = $hex('#7a6f60'); $white = $hex('#ffffff');

imagefilledrectangle($im, 0, 0, $W, $H, $bg);
imagefilledrectangle($im, 0, $H - 18, $W, $H, $gold);
imagefilledellipse($im, 1060, 120, 420, 420, $hex('#f1e7d3'));

// โลโก้ TJC Tax: กรอบครีม + ตัว T เส้นคู่ (เหมือน public/assets/img/logo.svg) วาดที่ 120px
$lx = 85; $ly = 100; $u = 120 / 64;   // 1 หน่วยของ viewBox 64
$cream = $hex('#f3e6c8'); $brown = $hex('#7d5f1b');
$rr = (int) (15 * $u);
imagefilledrectangle($im, $lx + $rr, $ly, $lx + 120 - $rr, $ly + 120, $cream);
imagefilledrectangle($im, $lx, $ly + $rr, $lx + 120, $ly + 120 - $rr, $cream);
foreach ([[$lx + $rr, $ly + $rr], [$lx + 120 - $rr, $ly + $rr], [$lx + $rr, $ly + 120 - $rr], [$lx + 120 - $rr, $ly + 120 - $rr]] as [$cx, $cy]) imagefilledellipse($im, $cx, $cy, $rr * 2, $rr * 2, $cream);
$bar = fn(float $x1, float $y1, float $x2, float $y2, float $w) => imagefilledrectangle($im, (int) ($lx + $x1 * $u), (int) ($ly + ($y1 - $w / 2) * $u), (int) ($lx + $x2 * $u), (int) ($ly + ($y2 + $w / 2) * $u), $brown);
$bar(16, 17, 48, 17, 3.6); $bar(16, 23, 48, 23, 3.6);
imagefilledrectangle($im, (int) ($lx + 28.5 * $u), (int) ($ly + 23 * $u), (int) ($lx + 35.5 * $u), (int) ($ly + 49 * $u), $brown);
imagefilledellipse($im, (int) ($lx + 47 * $u), (int) ($ly + 45 * $u), (int) (16 * $u), (int) (16 * $u), $goldDk);
$box = imagettfbbox(15, 0, $bold, '฿');
imagettftext($im, 15, 0, (int) ($lx + 47 * $u - ($box[2] - $box[0]) / 2), (int) ($ly + 45 * $u + 8), $white, $bold, '฿');
imagettftext($im, 44, 0, 230, 168, $text, $bold, $cfg['app_name']);
imagettftext($im, 20, 0, 233, 208, $muted, $reg, 'โดย TJC Corporation');

imagettftext($im, 64, 0, 85, 330, $text, $bold, 'คำนวณภาษีฟรี');
imagettftext($im, 64, 0, 85, 420, $goldDk, $bold, 'หานักบัญชีที่ไว้ใจได้');
imagettftext($im, 30, 0, 88, 505, $muted, $reg, 'ไฟล์ Excel งานบัญชีพร้อมใช้ จากนักบัญชีมืออาชีพ');

imagepng($im, $out, 9);
echo "saved $out\n";
