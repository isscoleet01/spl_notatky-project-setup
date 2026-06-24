# Локальний запуск усіх трьох сервісів у окремих вікнах (Windows / XAMPP).
$php = "C:\xampp\php\php.exe"
$root = Split-Path $PSScriptRoot -Parent

Write-Host "Запуск auth-сервісу на :8081" -ForegroundColor Green
Start-Process $php -ArgumentList "-S", "127.0.0.1:8081", "-t", "$root\services\auth\public" -WorkingDirectory $root

Write-Host "Запуск notes-сервісу на :8082" -ForegroundColor Green
Start-Process $php -ArgumentList "-S", "127.0.0.1:8082", "-t", "$root\services\notes\public" -WorkingDirectory $root

Write-Host "Запуск шлюзу на :8080" -ForegroundColor Green
Start-Process $php -ArgumentList "-S", "127.0.0.1:8080", "-t", "$root\gateway\public", "$root\gateway\public\index.php" -WorkingDirectory $root

Start-Sleep -Seconds 1
Write-Host "`nГотово. Відкрийте http://127.0.0.1:8080" -ForegroundColor Cyan
Write-Host "Демо-адмін: admin@diary.local / admin1234"
