<?php
namespace App\Common;

// Шифрування даних, що зберігаються (at-rest), та хешування паролів.
// Використовує AES-256-GCM (автентифіковане шифрування) через openssl.
final class Crypto
{
    private string $key;
    private const CIPHER = 'aes-256-gcm';

    public function __construct(string $secret)
    {
        // Похідний 256-бітний ключ із секрету застосунку.
        $this->key = hash('sha256', $secret, true);
    }

    // Зашифрувати рядок. Результат: base64(iv | tag | ciphertext).
    public function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Помилка шифрування даних');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    // Розшифрувати рядок назад у відкритий текст.
    public function decrypt(string $payload): string
    {
        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) < 28) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }

    // Хешування пароля (bcrypt). Перевірка - через verify.
    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 11]);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }
}
