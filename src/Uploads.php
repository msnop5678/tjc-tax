<?php
declare(strict_types=1);

/**
 * รับไฟล์อัปโหลด
 * - ไฟล์ที่ขาย: เก็บใน storage/ (นอก public) ชื่อสุ่ม ไม่มีนามสกุล → รันเป็นสคริปต์ไม่ได้
 * - รูปพรีวิว: เก็บใน public/uploads/ ตรวจว่าเป็นรูปจริง ตั้งชื่อใหม่ตามชนิดที่ตรวจพบ
 */
final class Uploads
{
    private static function cfg(string $k): mixed
    {
        return $GLOBALS['config']['shop'][$k];
    }

    public static function errorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'ไฟล์ใหญ่เกินกำหนด',
            UPLOAD_ERR_PARTIAL => 'อัปโหลดไม่สมบูรณ์ กรุณาลองใหม่',
            UPLOAD_ERR_NO_FILE => 'ไม่ได้เลือกไฟล์',
            default => 'อัปโหลดไม่สำเร็จ (รหัส ' . $code . ')',
        };
    }

    /** @return array{0: ?array, 1: ?string} [ข้อมูลไฟล์, error] */
    public static function storeProductFile(array $f): array
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return [null, self::errorMessage((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE))];
        }
        $name = self::cleanName((string) $f['name']);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, self::cfg('allowed_files'), true)) {
            return [null, 'รองรับเฉพาะไฟล์ ' . implode(', ', self::cfg('allowed_files'))];
        }
        $size = (int) $f['size'];
        if ($size <= 0 || $size > self::cfg('max_file_mb') * 1024 * 1024) {
            return [null, 'ไฟล์ต้องไม่เกิน ' . self::cfg('max_file_mb') . ' MB'];
        }
        if (!is_uploaded_file($f['tmp_name']) && PHP_SAPI !== 'cli') {
            return [null, 'ไฟล์ไม่ถูกต้อง'];
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: 'application/octet-stream';
        // กันไฟล์สคริปต์ที่แอบเปลี่ยนนามสกุล
        if (preg_match('#^(text/x-php|application/x-php|application/x-httpd-php|application/x-dosexec|application/x-executable)#', $mime)) {
            return [null, 'ไม่อนุญาตไฟล์ชนิดนี้'];
        }

        $dir = self::cfg('storage_dir') . '/' . date('Y/m');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return [null, 'ไม่สามารถสร้างโฟลเดอร์เก็บไฟล์ได้'];
        }
        $stored = bin2hex(random_bytes(16));
        $dest = $dir . '/' . $stored;
        $moved = PHP_SAPI === 'cli' ? copy($f['tmp_name'], $dest) : move_uploaded_file($f['tmp_name'], $dest);
        if (!$moved) {
            return [null, 'บันทึกไฟล์ไม่สำเร็จ'];
        }
        // สแกนมัลแวร์ทันที: พบ → ไม่รับไฟล์ / สแกนไม่ได้ (ไม่มีโปรแกรมหรือ error) → เก็บไว้เป็น "ยังไม่สแกน"
        $scan = Scanner::scan($dest);
        if ($scan['status'] === 'infected') {
            @unlink($dest);
            error_log('[scanner] rejected upload "' . $name . '": ' . $scan['detail']);
            return [null, 'ตรวจพบมัลแวร์ในไฟล์ (' . $scan['detail'] . ') — ระบบไม่รับไฟล์นี้ กรุณาสแกนเครื่องของคุณแล้วส่งไฟล์ใหม่'];
        }

        return [[
            'scan_status'  => $scan['status'] === 'clean' ? 'clean' : 'pending',
            'storage_path' => date('Y/m') . '/' . $stored,   // path สัมพัทธ์กับ storage_dir
            'file_name'    => $name,
            'ext'          => $ext,
            'size_bytes'   => $size,
            'mime'         => $mime,
            'sha256'       => hash_file('sha256', $dest),
            'has_macro'    => in_array($ext, self::cfg('macro_files'), true),
        ], null];
    }

    public static function absolutePath(string $storagePath): string
    {
        $base = realpath(self::cfg('storage_dir'));
        $full = realpath(self::cfg('storage_dir') . '/' . $storagePath);
        // กัน path traversal
        if ($base === false || $full === false || !str_starts_with($full, $base . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('invalid storage path');
        }
        return $full;
    }

    /** @return array{0: ?string, 1: ?string} [url, error] */
    public static function storeImage(array $f): array
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return [null, self::errorMessage((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE))];
        }
        if ((int) $f['size'] > self::cfg('max_image_mb') * 1024 * 1024) {
            return [null, 'รูปต้องไม่เกิน ' . self::cfg('max_image_mb') . ' MB'];
        }
        $info = @getimagesize($f['tmp_name']);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]])) {
            return [null, 'รองรับเฉพาะรูป JPG, PNG, WEBP'];
        }
        if ($info[0] > 6000 || $info[1] > 6000) {
            return [null, 'รูปใหญ่เกินไป'];
        }
        $rel = 'uploads/products/' . date('Y/m');
        $dir = APP_ROOT . '/public/' . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return [null, 'ไม่สามารถสร้างโฟลเดอร์รูปได้'];
        }
        $file = bin2hex(random_bytes(12)) . '.' . $types[$info[2]];
        $moved = PHP_SAPI === 'cli' ? copy($f['tmp_name'], "$dir/$file") : move_uploaded_file($f['tmp_name'], "$dir/$file");
        return $moved ? ["$rel/$file", null] : [null, 'บันทึกรูปไม่สำเร็จ'];
    }

    /**
     * รูปโปรไฟล์: ครอปกลางเป็นสี่เหลี่ยมจัตุรัส ย่อเหลือ 256px แล้วบันทึกใหม่เป็น WEBP
     * (เข้ารหัสใหม่ทั้งไฟล์ = ตัดข้อมูล EXIF เช่นตำแหน่ง GPS ทิ้ง และกันไฟล์แฝงโค้ด)
     * @return array{0: ?string, 1: ?string} [url, error]
     */
    public static function storeAvatar(array $f): array
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return [null, self::errorMessage((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE))];
        if ((int) $f['size'] > 5 * 1024 * 1024) return [null, 'รูปต้องไม่เกิน 5 MB'];
        $info = @getimagesize($f['tmp_name']);
        $load = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
        if (!$info || !isset($load[$info[2]])) return [null, 'รองรับเฉพาะรูป JPG, PNG, WEBP'];
        if ($info[0] > 6000 || $info[1] > 6000 || $info[0] < 32 || $info[1] < 32) return [null, 'ขนาดรูปต้องอยู่ระหว่าง 32–6000 พิกเซล'];
        $src = @$load[$info[2]]($f['tmp_name']);
        if (!$src) return [null, 'อ่านไฟล์รูปไม่ได้'];
        $side = min($info[0], $info[1]);
        $size = min(256, $side);
        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2), $size, $size, $side, $side);
        $rel = 'uploads/avatars/' . date('Y/m');
        $dir = APP_ROOT . '/public/' . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) return [null, 'ไม่สามารถสร้างโฟลเดอร์รูปได้'];
        $file = bin2hex(random_bytes(12)) . '.webp';
        $ok = imagewebp($dst, "$dir/$file", 85);
        imagedestroy($src);
        imagedestroy($dst);
        return $ok ? ["$rel/$file", null] : [null, 'บันทึกรูปไม่สำเร็จ'];
    }

    public static function deleteImage(string $relUrl): void
    {
        if (!(str_starts_with($relUrl, 'uploads/products/') || str_starts_with($relUrl, 'uploads/avatars/')) || str_contains($relUrl, '..')) return;
        $p = APP_ROOT . '/public/' . $relUrl;
        if (is_file($p)) @unlink($p);
    }

    /** $_FILES['images'] แบบหลายไฟล์ → รายการไฟล์เดี่ยว */
    public static function normalizeMulti(?array $f): array
    {
        if (!$f || !is_array($f['name'] ?? null)) return [];
        $out = [];
        foreach ($f['name'] as $i => $n) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $out[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
        return $out;
    }

    private static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"<>:|?*]/u', '', $name) ?? 'file';
        return mb_substr($name, 0, 200) ?: 'file';
    }

    public static function humanSize(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : number_format(max(1, $bytes / 1024)) . ' KB';
    }
}
