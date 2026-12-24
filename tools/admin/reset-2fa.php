<?php
// ปิดยืนยันตัวตน 2 ขั้นของผู้ใช้ (กรณีโทรศัพท์หาย / ลบแอปไปแล้ว) — ใช้ได้เฉพาะคนที่เข้าเซิร์ฟเวอร์ได้
//   php tools/admin/reset-2fa.php <อีเมล หรือ ชื่อผู้ใช้>
// ผู้ใช้จะเข้าสู่ระบบด้วยรหัสผ่านอย่างเดียวได้ แล้วตั้งค่า 2 ขั้นใหม่ที่ "บัญชีของฉัน > ยืนยันตัวตน 2 ขั้น"
// (แอดมินจะถูกบังคับให้ตั้งใหม่ก่อนเข้าหน้าแอดมิน) — บันทึกลง admin_audit_log และส่งอีเมลแจ้งเจ้าของบัญชี
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

if (PHP_SAPI !== 'cli') exit;
$login = trim($argv[1] ?? '');
if ($login === '') exit("ใช้งาน: php tools/admin/reset-2fa.php <อีเมล หรือ ชื่อผู้ใช้>\n");

$st = Database::pdo()->prepare('SELECT id, role, totp_enabled_at FROM users WHERE email = ? AND deleted_at IS NULL');
$st->execute([Auth::loginToEmail($login)]);
$u = $st->fetch();
if (!$u) exit("ไม่พบบัญชี $login\n");
if (!$u['totp_enabled_at']) exit("บัญชี $login ไม่ได้เปิดยืนยันตัวตน 2 ขั้นอยู่แล้ว\n");

TwoFactor::disable((int) $u['id']);
Notify::twoFactorChanged((int) $u['id'], false, 'เซิร์ฟเวอร์ (ผู้ดูแลระบบ)');
AdminLog::record(null, 'tools/admin/reset-2fa.php', '2fa_reset_cli', (string) $u['id'], $login);
echo "ปิดยืนยันตัวตน 2 ขั้นของ $login แล้ว" . ($u['role'] === 'admin' ? ' (ต้องตั้งใหม่ก่อนเข้าหน้าแอดมิน)' : '') . "\n";
