#!/usr/bin/env bash
# Локальний запуск усіх трьох сервісів (Linux / macOS).
set -e
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

php -S 127.0.0.1:8081 -t services/auth/public &
php -S 127.0.0.1:8082 -t services/notes/public &
php -S 127.0.0.1:8080 -t gateway/public gateway/public/index.php &

echo "Готово. Відкрийте http://127.0.0.1:8080"
echo "Демо-адмін: admin@diary.local / admin1234"
wait
