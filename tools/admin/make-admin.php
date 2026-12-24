<?php
// สร้าง/ตั้งผู้ใช้เป็นแอดมิน พร้อมตั้งรหัสผ่าน
//   php tools/admin/make-admin.php <email> [รหัสผ่าน] [ชื่อที่แสดง]
//   - ถ้ายังไม่มีบัญชี → สร้างใหม่เป็นแอดมิน
//   - ถ้ามีแล้ว → ตั้งเป็นแอดมิน และตั้งรหัสผ่านใหม่ (ถ้าระบุ หรือบัญชีใหม่)
//   - ไม่ระบุรหัสผ่าน → สุ่มรหัสที่ปลอดภัยให้ แล้วแสดงครั้งเดียว
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

if (PHP_SAPI !== 'cli') exit;
$email = mb_strtolower(trim($argv[1] ?? ''));
$password = $argv[2] ?? '';
$name = trim($argv[3] ?? '') ?: 'ผู้ดูแลระบบ';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) exit("ใช้งาน: php tools/admin/make-admin.php <email> [รหัสผ่าน] [ชื่อที่แสดง]\n");
if ($password !== '' && (strlen($password) < 8 || strlen($password) > 200)) exit("รหัสผ่านต้องยาว 8–200 ตัวอักษร\n");

$pdo = Database::pdo();
$st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$st->execute([$email]);
$uid = (int) $st->fetchColumn();

// บัญชีเดิม + ไม่ระบุรหัส → ตั้งเป็นแอดมินอย่างเดียว ไม่แตะรหัสผ่าน
if ($uid && $password === '') {
    $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$uid]);
    exit("ตั้ง $email เป็นแอดมินแล้ว (รหัสผ่านเดิม)\n");
}

$generated = false;
if ($password === '') {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    for ($i = 0; $i < 16; $i++) $password .= $chars[random_int(0, strlen($chars) - 1)];
    $generated = true;
}

if (!$uid) {
    $uid = Auth::register($email, $password, $name, 'admin');
    echo "สร้างบัญชีแอดมินใหม่: $email\n";
} else {
    $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$uid]);
    Auth::setPassword($uid, $password);   // อุปกรณ์อื่นจะถูกออกจากระบบ
    echo "ตั้ง $email เป็นแอดมินและตั้งรหัสผ่านใหม่แล้ว\n";
}
echo "รหัสผ่าน: $password\n";
if ($generated) echo "(สุ่มให้อัตโนมัติ — จดเก็บไว้ แล้วเปลี่ยนได้ที่ บัญชีของฉัน → เปลี่ยนรหัสผ่าน)\n";
