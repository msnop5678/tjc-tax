<?php
declare(strict_types=1);

/**
 * เข้ารหัสแบบถอดกลับได้ (AES-256-GCM) สำหรับข้อมูลที่แอดมินต้องเปิดดูภายหลัง
 * คีย์: ค่า APP_KEY (base64 32 ไบต์) หรือไฟล์ storage/secret.key ที่สร้างให้อัตโนมัติครั้งแรก
 * ห้ามหายและห้ามเปลี่ยน — ถ้าคีย์เปลี่ยน ข้อมูลที่เข้ารหัสไว้จะถอดไม่ได้ (คืน null)
 */
final class Secret
{
    private static function key(): string
    {
        static $key = null;
        if ($key !== null) return $key;
        $env = getenv('APP_KEY');
        if ($env && strlen($raw = (string) base64_decode($env, true)) === 32) return $key = $raw;
        $file = APP_ROOT . '/storage/secret.key';
        if (!is_file($file)) {
            file_put_contents($file, base64_encode(random_bytes(32)), LOCK_EX);
            @chmod($file, 0600);
        }
        $raw = base64_decode(trim((string) file_get_contents($file)), true);
        if ($raw === false || strlen($raw) !== 32) throw new RuntimeException('storage/secret.key ไม่ถูกต้อง');
        return $key = $raw;
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return 'v1:' . base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(?string $box): ?string
    {
        if (!$box || !str_starts_with($box, 'v1:')) return null;
        $raw = base64_decode(substr($box, 3), true);
        if ($raw === false || strlen($raw) < 29) return null;
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }
}
