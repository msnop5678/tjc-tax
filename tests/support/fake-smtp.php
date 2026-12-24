<?php
// เซิร์ฟเวอร์ SMTP ปลอมสำหรับทดสอบ: รับ 1 การเชื่อมต่อ แล้วบันทึกบทสนทนาลงไฟล์
// php tests/support/fake-smtp.php <port> <output-file> [reject-auth]
declare(strict_types=1);

[$_, $port, $out] = $argv + [null, '2525', 'smtp-out.txt'];
$rejectAuth = ($argv[3] ?? '') === 'reject-auth';
$srv = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$srv) { fwrite(STDERR, "listen failed: $errstr\n"); exit(1); }
echo "READY\n";
$c = stream_socket_accept($srv, 20);
if (!$c) exit(1);

$log = '';
$say = function (string $s) use ($c, &$log) { fwrite($c, $s . "\r\n"); $log .= "S: $s\n"; };
$say('220 fake.smtp ESMTP');
$inData = false; $data = '';
while (($line = fgets($c)) !== false) {
    if ($inData) {
        if (rtrim($line, "\r\n") === '.') { $inData = false; $say('250 OK queued'); continue; }
        $data .= $line;
        continue;
    }
    $log .= 'C: ' . rtrim($line) . "\n";
    $cmd = strtoupper(substr(trim($line), 0, 4));
    switch ($cmd) {
        case 'EHLO': fwrite($c, "250-fake.smtp\r\n250-AUTH LOGIN PLAIN\r\n250 8BITMIME\r\n"); break;
        case 'AUTH': $say('334 VXNlcm5hbWU6');
            $u = base64_decode(trim(fgets($c))); $say('334 UGFzc3dvcmQ6');
            $p = base64_decode(trim(fgets($c)));
            $log .= "AUTH-USER: $u\nAUTH-PASS: $p\n";
            $rejectAuth ? $say('535 Authentication failed') : $say('235 Authenticated');
            break;
        case 'MAIL': case 'RCPT': $say('250 OK'); break;
        case 'DATA': $say('354 End data with <CR><LF>.<CR><LF>'); $inData = true; break;
        case 'QUIT': $say('221 Bye'); break 2;
        default: $say('502 Unknown');
    }
}
file_put_contents($out, $log . "\n=====DATA=====\n" . $data);
