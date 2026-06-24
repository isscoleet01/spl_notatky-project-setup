<?php
namespace App\Gateway;

// Робота з PHP-сесіями. Зберігає токен доступу й дані користувача на сервері,
// клієнт отримує лише cookie сесії - токен ніколи не залишає сервер.
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,        // cookie недоступна для JavaScript (захист від XSS-крадіжки)
            'samesite' => 'Lax',       // захист від CSRF між сайтами
        ]);
        session_name('DIARYSESS');
        session_start();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
    }

    public static function login(string $token, array $user): void
    {
        session_regenerate_id(true);   // захист від фіксації сесії
        $_SESSION['token'] = $token;
        $_SESSION['user'] = $user;
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function token(): ?string
    {
        return $_SESSION['token'] ?? null;
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function csrf(): string
    {
        return $_SESSION['csrf'] ?? '';
    }

    public static function isAuthenticated(): bool
    {
        return !empty($_SESSION['token']);
    }
}
