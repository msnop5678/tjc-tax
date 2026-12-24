<?php
// clamd ปลอมสำหรับทดสอบ: รับโปรโตคอล INSTREAM แล้วตอบ "FOUND" ถ้าข้อมูลมีข้อความ FAKE-MALWARE-FOR-TESTS
// (ไม่ใช้ไฟล์ EICAR จริง เพราะ Windows Defender บนเครื่องพัฒนาจะกักไฟล์ทันที)
// รัน: php tests/support/fake-clamd.php 127.0.0.1:3399
$addr = $argv[1] ?? '127.0.0.1:3399';
$srv = stream_socket_server("tcp://$addr", $errno, $errstr);
if (!$srv) { fwrite(STDERR, "listen failed: $errstr\n"); exit(1); }
while ($c = @stream_socket_accept($srv, -1)) {
    $cmd = '';
    while (!str_ends_with($cmd, "\0") && ($ch = fread($c, 1)) !== '' && $ch !== false) $cmd .= $ch;
    $data = '';
    while (true) {
        $len = fread($c, 4);
        if (strlen($len) < 4) break;
        $n = unpack('N', $len)[1];
        if ($n === 0) break;
        while ($n > 0 && ($chunk = fread($c, $n)) !== '' && $chunk !== false) { $data .= $chunk; $n -= strlen($chunk); }
    }
    fwrite($c, str_contains($data, 'FAKE-MALWARE-FOR-TESTS') ? "stream: Test.Fake-Malware FOUND\0" : "stream: OK\0");
    fclose($c);
}
