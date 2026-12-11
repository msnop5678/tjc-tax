<?php
// สร้างรูป Open Graph เริ่มต้น (1200x630) ไว้ที่ public/assets/img/og-default.png
// ใช้: php tools/make-og-image.php   (ต้องมีฟอนต์ Leelawadee UI ของ Windows หรือส่ง path ฟอนต์ไทยเป็น argument)
declare(strict_types=1);
$cfg   = require __DIR__ . '/../config/config.php';
$bold  = $argv[1] ?? 'C:/Windows/Fonts/LeelaUIb.ttf';
$reg   = $argv[2] ?? 'C:/Windows/Fonts/LeelawUI.ttf';
$out   = __DIR__ . '/../public/assets/img/og-default.png';
@mkdir(dirname($out), 0775, true);

$W = 1200; $H = 630;
$im = imagecreatetruecolor($W, $H);
imageantialias($im, true);
$hex = fn(string $h) => imagecolorallocate($im, ...sscanf($h, '#%02x%02x%02x'));
$bg = $hex('#faf7f2'); $gold = $hex('#b88e2f'); $goldDk = $hex('#9a7624'); $text = $hex('#3a3a3a'); $muted = $hex('#7a6f60'); $white = $hex('#ffffff');

imagefilledrectangle($im, 0, 0, $W, $H, $bg);
imagefilledrectangle($im, 0, $H - 18, $W, $H, $gold);
imagefilledellipse($im, 1060, 120, 420, 420, $hex('#f1e7d3'));

// ตรา ฿
imagefilledellipse($im, 140, 160, 110, 110, $gold);
$box = imagettfbbox(56, 0, $bold, '฿');
imagettftext($im, 56, 0, (int) (140 - ($box[2] - $box[0]) / 2), 182, $white, $bold, '฿');
imagettftext($im, 40, 0, 215, 178, $text, $bold, $cfg['app_name']);

imagettftext($im, 64, 0, 85, 330, $text, $bold, 'คำนวณภาษีฟรี');
imagettftext($im, 64, 0, 85, 420, $goldDk, $bold, 'หานักบัญชีที่ไว้ใจได้');
imagettftext($im, 30, 0, 88, 505, $muted, $reg, 'ไฟล์ Excel งานบัญชีพร้อมใช้ จากนักบัญชีมืออาชีพ');

imagepng($im, $out, 9);
echo "saved $out\n";
