<?php
declare(strict_types=1);

/**
 * SMTP client ขนาดเล็ก (ไม่ต้องติดตั้งไลบรารีเพิ่ม)
 * รองรับ STARTTLS (587), SSL (465), AUTH LOGIN/PLAIN, UTF-8, multipart/alternative
 */
final class SmtpTransport
{
    /** @var resource|null */
    private $sock = null;
    private array $log = [];

    public function __construct(private array $cfg) {}

    public function send(string $fromEmail, string $fromName, string $toEmail, string $toName, string $subject, string $html, string $text): void
    {
        $this->log = [];
        try {
            $this->connect();
            $this->cmd('MAIL FROM:<' . self::addr($fromEmail) . '>', [250]);
            $this->cmd('RCPT TO:<' . self::addr($toEmail) . '>', [250, 251]);
            $this->cmd('DATA', [354]);
            $msg = self::buildMessage($fromEmail, $fromName, $toEmail, $toName, $subject, $html, $text);
            // dot-stuffing: บรรทัดที่ขึ้นต้นด้วย "." ต้องเติม "." อีกตัว
            $msg = preg_replace('/^\./m', '..', $msg);
            $this->write($msg . "\r\n.");
            $this->expect([250]);
            $this->cmd('QUIT', [221]);
        } finally {
            if ($this->sock) { @fclose($this->sock); $this->sock = null; }
        }
    }

    private function connect(): void
    {
        $c = $this->cfg;
        if (($c['host'] ?? '') === '') throw new RuntimeException('ยังไม่ได้ตั้งค่า SMTP host');
        $enc = $c['encryption'] ?? 'tls';
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . (int) $c['port'];
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $c['host']]]);
        $sock = @stream_socket_client($remote, $errno, $errstr, (float) ($c['timeout'] ?? 15), STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) throw new RuntimeException("เชื่อมต่อ SMTP ไม่ได้: $errstr ($errno)");
        stream_set_timeout($sock, (int) ($c['timeout'] ?? 15));
        $this->sock = $sock;

        $this->expect([220]);
        $host = gethostname() ?: 'localhost';
        $ehlo = $this->cmd("EHLO $host", [250]);
        if ($enc === 'tls') {
            if (!str_contains(strtoupper($ehlo), 'STARTTLS')) throw new RuntimeException('เซิร์ฟเวอร์ไม่รองรับ STARTTLS');
            $this->cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('เปิด TLS ไม่สำเร็จ');
            }
            $ehlo = $this->cmd("EHLO $host", [250]);
        }
        if (($c['username'] ?? '') !== '') {
            if (preg_match('/AUTH[ =][^\r\n]*LOGIN/i', $ehlo)) {
                $this->cmd('AUTH LOGIN', [334]);
                $this->cmd(base64_encode($c['username']), [334], true);
                $this->cmd(base64_encode($c['password']), [235], true);
            } else {
                $this->cmd('AUTH PLAIN ' . base64_encode("\0{$c['username']}\0{$c['password']}"), [235], true);
            }
        }
    }

    private function cmd(string $line, array $ok, bool $secret = false): string
    {
        $this->log[] = 'C: ' . ($secret ? '***' : $line);
        $this->write($line);
        return $this->expect($ok);
    }

    private function write(string $data): void
    {
        if (fwrite($this->sock, $data . "\r\n") === false) throw new RuntimeException('เขียนข้อมูลไป SMTP ไม่สำเร็จ');
    }

    private function expect(array $codes): string
    {
        $resp = '';
        while (($line = fgets($this->sock, 1024)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;    // บรรทัดสุดท้ายของคำตอบ
        }
        $this->log[] = 'S: ' . trim($resp);
        $code = (int) substr($resp, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new RuntimeException('SMTP ' . ($resp === '' ? 'ไม่ตอบสนอง (timeout)' : trim($resp)));
        }
        return $resp;
    }

    public function lastLog(): array { return $this->log; }

    private static function addr(string $email): string
    {
        // กัน header/command injection
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/', $email)) {
            throw new InvalidArgumentException('อีเมลไม่ถูกต้อง');
        }
        return $email;
    }

    private static function encodeHeader(string $s): string
    {
        $s = str_replace(["\r", "\n"], ' ', $s);
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    public static function buildMessage(string $fromEmail, string $fromName, string $toEmail, string $toName, string $subject, string $html, string $text): string
    {
        $boundary = 'b' . bin2hex(random_bytes(12));
        $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
        $from = $fromName !== '' ? self::encodeHeader($fromName) . ' <' . self::addr($fromEmail) . '>' : self::addr($fromEmail);
        $to = $toName !== '' ? self::encodeHeader($toName) . ' <' . self::addr($toEmail) . '>' : self::addr($toEmail);
        $h = [
            'Date: ' . date('r'),
            'From: ' . $from,
            'To: ' . $to,
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $part = fn(string $type, string $body) => "--$boundary\r\nContent-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . rtrim(chunk_split(base64_encode($body), 76, "\r\n")) . "\r\n";
        return implode("\r\n", $h) . "\r\n\r\n" . $part('text/plain', $text) . $part('text/html', $html) . "--$boundary--";
    }
}
