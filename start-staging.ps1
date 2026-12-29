$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

$env:APP_ENV = "staging"
$dbPath = Join-Path $PSScriptRoot "database\staging.sqlite"
if (-not (Test-Path $dbPath)) {
    New-Item -ItemType File -Path $dbPath -Force | Out-Null
}
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = $dbPath

Write-Host "Menyiapkan database staging terpisah di $dbPath ..." -ForegroundColor Cyan
php artisan --env=staging config:clear
php artisan --env=staging migrate --force
php artisan --env=staging staging:setup --if-empty --with-2fa

Write-Host ""
Write-Host "Menjalankan server Staging di http://127.0.0.1:8088 (100% terpisah dari penapict.my.id)" -ForegroundColor Green
Write-Host "Untuk cek OTP 2FA semua akun uji, buka terminal baru lalu jalankan: php artisan --env=staging staging:otp" -ForegroundColor Yellow
php artisan --env=staging serve --host=127.0.0.1 --port=8088
