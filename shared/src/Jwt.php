<?php
namespace App\Common;

// Власна реалізація JSON Web Token (HS256).
// Токени видає auth-сервіс, перевіряють усі сервіси та шлюз.
final class Jwt
{
    public function __construct(private string $secret)
    {
    }

    public function issue(array $claims, int $ttlSeconds = 3600): string
    {
        $now = time();
        $payload = array_merge($claims, [
            'iat' => $now,
            'exp' => $now + $ttlSeconds,
        ]);
        $header = $this->b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $this->b64(json_encode($payload));
        $sig = $this->b64($this->sign("$header.$body"));
        return "$header.$body.$sig";
    }

    // Перевірити підпис і строк дії. Повертає claims або null.
    public function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$header, $body, $sig] = $parts;
        $expected = $this->b64($this->sign("$header.$body"));
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $claims = json_decode($this->b64decode($body), true);
        if (!is_array($claims) || ($claims['exp'] ?? 0) < time()) {
            return null;
        }
        return $claims;
    }

    private function sign(string $data): string
    {
        return hash_hmac('sha256', $data, $this->secret, true);
    }

    private function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function b64decode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'), true) ?: '';
    }
}
