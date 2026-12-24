<?php
declare(strict_types=1);

/**
 * อีเมล: สร้างจาก template → เก็บลง email_outbox → ส่ง (ทันทีหรือผ่าน tools/cron/send-mail.php)
 * การส่งอีเมลล้มเหลวต้องไม่ทำให้งานหลัก (สั่งซื้อ, ส่งคำขอ) ล้มตาม
 */
final class Mail
{
    private static function cfg(): array { return $GLOBALS['config']['mail']; }

    /** สร้างอีเมลจาก src/emails/{template}.php คืน [subject, html, text] */
    public static function render(string $template, array $vars): array
    {
        if (!preg_match('/^[a-z0-9_]+$/', $template)) throw new InvalidArgumentException('bad template');
        $subject = '';
        $preheader = '';
        extract($vars, EXTR_SKIP);
        ob_start();
        require APP_ROOT . "/src/emails/$template.php";   // กำหนด $subject (และ $preheader) แล้วพิมพ์เนื้อหา
        $content = ob_get_clean();
        ob_start();
        require APP_ROOT . '/src/emails/_layout.php';
        $html = ob_get_clean();
        return [$subject, $html, self::htmlToText($content)];
    }

    /** เข้าคิวและ (ถ้าตั้งไว้) ส่งทันที คืน id ในคิว หรือ null ถ้าผิดพลาด */
    public static function queue(string $toEmail, ?string $toName, string $template, array $vars = []): ?int
    {
        try {
            if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL) || !Auth::hasEmail($toEmail)) return null;   // บัญชีที่สมัครด้วยชื่อผู้ใช้ไม่มีอีเมลให้ส่ง
            [$subject, $html, $text] = self::render($template, $vars + ['toName' => $toName]);
            $pdo = Database::pdo();
            $pdo->prepare('INSERT INTO email_outbox (to_email, to_name, template, subject, html, text_body) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$toEmail, $toName, $template, $subject, $html, $text]);
            $id = (int) $pdo->lastInsertId();
            if (self::cfg()['send_immediately']) self::deliver($id);
            return $id;
        } catch (Throwable $ex) {
            error_log("[mail] queue $template to $toEmail failed: " . $ex->getMessage());
            return null;
        }
    }

    /** ส่งอีเมล 1 ฉบับจากคิว (จองแถวก่อน กันส่งซ้ำเมื่อมีหลาย worker) */
    public static function deliver(int $id): bool
    {
        $pdo = Database::pdo();
        $claim = $pdo->prepare("UPDATE email_outbox SET status = 'sending', attempts = attempts + 1 WHERE id = ? AND status = 'queued' AND send_after <= NOW()");
        $claim->execute([$id]);
        if ($claim->rowCount() !== 1) return false;
        $m = $pdo->query("SELECT * FROM email_outbox WHERE id = $id")->fetch();

        try {
            self::transport($m);
            $pdo->prepare("UPDATE email_outbox SET status = 'sent', sent_at = NOW(), last_error = NULL WHERE id = ?")->execute([$id]);
            return true;
        } catch (Throwable $ex) {
            $max = (int) self::cfg()['max_attempts'];
            $failed = (int) $m['attempts'] >= $max;
            $delayMin = min(240, 2 ** (int) $m['attempts']);   // ลองใหม่ใน 2, 4, 8, 16... นาที
            $pdo->prepare("UPDATE email_outbox SET status = ?, last_error = ?, send_after = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?")
                ->execute([$failed ? 'failed' : 'queued', mb_substr($ex->getMessage(), 0, 500), $delayMin, $id]);
            error_log("[mail] deliver #$id failed: " . $ex->getMessage());
            return false;
        }
    }

    private static function transport(array $m): void
    {
        $cfg = self::cfg();
        switch ($cfg['driver']) {
            case 'log':
                $dir = APP_ROOT . '/storage/mail';
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                $eml = SmtpTransport::buildMessage($cfg['from_email'], $cfg['from_name'], $m['to_email'], (string) $m['to_name'], $m['subject'], $m['html'], $m['text_body']);
                file_put_contents("$dir/" . sprintf('%06d', $m['id']) . '-' . $m['template'] . '.eml', $eml);
                return;
            case 'smtp':
                (new SmtpTransport($cfg['smtp']))->send($cfg['from_email'], $cfg['from_name'], $m['to_email'], (string) $m['to_name'], $m['subject'], $m['html'], $m['text_body']);
                return;
            default:
                throw new RuntimeException('ไม่รู้จัก mail driver: ' . $cfg['driver']);
        }
    }

    /** ส่งทันทีโดยไม่ผ่านคิวในฐานข้อมูล (ใช้แจ้ง error ตอนฐานข้อมูลล่ม) — throw ถ้าส่งไม่ได้ */
    public static function sendDirect(string $toEmail, string $toName, string $template, array $vars = []): void
    {
        [$subject, $html, $text] = self::render($template, $vars + ['toName' => $toName]);
        self::transport(['id' => (int) (microtime(true) * 1000) % 1000000, 'template' => $template, 'to_email' => $toEmail, 'to_name' => $toName,
                         'subject' => $subject, 'html' => $html, 'text_body' => $text]);
    }

    /** ส่งอีเมลที่ค้างในคิว (เรียกจาก cron / Task Scheduler) */
    public static function processQueue(int $limit = 50): array
    {
        $pdo = Database::pdo();
        // แถวที่ค้างสถานะ sending เกิน 10 นาที (เช่น worker ตาย) ให้กลับเข้าคิว
        $pdo->exec("UPDATE email_outbox SET status = 'queued' WHERE status = 'sending' AND send_after < DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        $ids = $pdo->query("SELECT id FROM email_outbox WHERE status = 'queued' AND send_after <= NOW() ORDER BY id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_COLUMN);
        $ok = 0;
        foreach ($ids as $id) if (self::deliver((int) $id)) $ok++;
        return ['sent' => $ok, 'failed' => count($ids) - $ok];
    }

    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#si', '$2 ($1)', $html);
        $html = preg_replace('#<(br|/p|/div|/tr|/h\d|/li)[^>]*>#i', "\n", $html);
        $html = preg_replace('#<li[^>]*>#i', '• ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        return trim(preg_replace("/\n\s*\n\s*\n+/", "\n\n", preg_replace('/^ +| +$/m', '', $text)));
    }
}
