# หา php.exe ในเครื่องนี้แล้วพิมพ์ path ออกมา (แต่ละคนติดตั้ง XAMPP ไว้คนละที่)
#   powershell -NoProfile -ExecutionPolicy Bypass -File tools\dev\find-php.ps1
# ลำดับ: ตัวแปร PHP_BIN → PATH → XAMPP ที่เปิดอยู่ → โฟลเดอร์ติดตั้งที่พบบ่อยในทุกไดรฟ์
[Console]::OutputEncoding = New-Object System.Text.UTF8Encoding $false
$found = @()
if ($env:PHP_BIN) { $found += $env:PHP_BIN }
$found += Get-Command php -CommandType Application -ErrorAction SilentlyContinue | ForEach-Object { $_.Source }
$found += Get-Process mysqld, httpd -ErrorAction SilentlyContinue | Where-Object { $_.Path } |
    ForEach-Object { Join-Path (Split-Path (Split-Path (Split-Path $_.Path))) 'php\php.exe' }
foreach ($d in Get-PSDrive -PSProvider FileSystem) {
    foreach ($p in 'xampp\php\php.exe', '*\xampp\php\php.exe', 'laragon\bin\php\*\php.exe') {
        $found += Get-Item (Join-Path $d.Root $p) -ErrorAction SilentlyContinue | ForEach-Object { $_.FullName }
    }
}
foreach ($php in $found) {
    # ต้องมี pdo_mysql ไม่อย่างนั้นต่อฐานข้อมูลไม่ได้
    if ((Test-Path -LiteralPath $php -PathType Leaf) -and ((& $php -m) -contains 'pdo_mysql')) { $php; exit 0 }
}
[Console]::Error.WriteLine('PHP with pdo_mysql not found. Install XAMPP, or set PHP_BIN to the full path of php.exe')
exit 1
