# รันชุดทดสอบทั้งหมด: powershell -File tests\run-all.ps1
# ต้องเปิด Apache + MySQL ใน XAMPP และมีข้อมูลตัวอย่าง (php tools/seed-demo.php)
$php = "D:\xampp\php\php.exe"
Set-Location (Split-Path $PSScriptRoot -Parent)
$failed = 0
"== tax-engine";  node tests\tax-engine.test.js | Select-Object -Last 1; if ($LASTEXITCODE) { $failed++ }
"== sme-calculators"; node tests\sme-calculators.test.js | Select-Object -Last 1; if ($LASTEXITCODE) { $failed++ }
foreach ($t in "directory-e2e", "shop-e2e", "email-e2e", "payment-e2e", "consultations-e2e", "payout-e2e", "password-e2e", "positions-e2e", "products-admin-e2e", "seo-login-e2e", "site-pages-e2e", "account-data-e2e", "receipt-email-e2e", "scanner-e2e", "security-e2e", "team-e2e") {
    "== $t"
    & $php "tests\$t.php" | Select-String -Pattern "✗|ผ่าน,"
    if ($LASTEXITCODE) { $failed++ }
}
if ($failed) { "`nมีชุดทดสอบไม่ผ่าน $failed ชุด"; exit 1 } else { "`nผ่านทุกชุด" }
