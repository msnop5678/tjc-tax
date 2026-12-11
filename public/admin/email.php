<?php
// ดูตัวอย่างอีเมล 1 ฉบับ (แสดงใน iframe ของหน้าแอดมิน)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$me = Auth::requireLogin();
if ($me['role'] !== 'admin') not_found();
$st = Database::pdo()->prepare('SELECT html FROM email_outbox WHERE id = ?');
$st->execute([(int) input('id')]);
$html = $st->fetchColumn();
if ($html === false) not_found();

// อีเมลอาจมีลิงก์รีเซ็ตรหัสผ่าน: ห้าม cache, ห้ามรันสคริปต์, ห้ามฝังในเว็บอื่น
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; img-src * data:; style-src 'unsafe-inline'; frame-ancestors 'self'");
header('Cache-Control: private, no-store');
echo $html;
