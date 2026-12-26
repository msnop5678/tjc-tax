# รันชุดทดสอบทั้งหมด: powershell -File tests\run-all.ps1
# ต้องเปิด Apache + MySQL ใน XAMPP และมีข้อมูลตัวอย่าง (php tools/dev/seed-demo.php)
Set-Location (Split-Path $PSScriptRoot -Parent)
$php = & "$PWD\tools\dev\find-php.ps1"
if (-not $php) { exit 1 }
$env:PHP_BIN = $php
$failed = 0
"== tax-engine";  node tests\calculators\tax-engine.test.js | Select-Object -Last 1; if ($LASTEXITCODE) { $failed++ }
"== sme-calculators"; node tests\calculators\sme-calculators.test.js | Select-Object -Last 1; if ($LASTEXITCODE) { $failed++ }
foreach ($t in "directory\directory-e2e", "shop\shop-e2e", "site\email-e2e", "payments\payment-e2e", "payments\consultations-e2e", "payments\payout-e2e", "accounts\password-e2e", "directory\positions-e2e", "shop\products-admin-e2e", "site\seo-login-e2e", "site\site-pages-e2e", "site\csrf.test", "site\web-security-e2e", "accounts\account-data-e2e", "accounts\receipt-email-e2e", "shop\scanner-e2e", "accounts\security-e2e", "accounts\team-e2e") {
    "== $t"
    & $php "tests\$t.php" | Select-String -Pattern "✗|ผ่าน,"
    if ($LASTEXITCODE) { $failed++ }
}
if ($failed) { "`nมีชุดทดสอบไม่ผ่าน $failed ชุด"; exit 1 } else { "`nผ่านทุกชุด" }
