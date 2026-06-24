<?php
namespace App\Common;

// Обмеження частоти запитів (захист від перебору паролів і DoS).
// Лічильник зберігається у файлах за ключем (IP + дія).
final class RateLimiter
{
    public function __construct(private string $dir)
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    // Дозволити дію, якщо за вікно $window секунд зроблено менше $limit спроб.
    public function allow(string $key, int $limit, int $window): bool
    {
        $file = $this->dir . '/' . md5($key) . '.rl';
        $now = time();
        $hits = [];
        if (is_file($file)) {
            $hits = json_decode((string) file_get_contents($file), true) ?: [];
        }
        $hits = array_values(array_filter($hits, static fn($t) => $t > $now - $window));
        if (count($hits) >= $limit) {
            return false;
        }
        $hits[] = $now;
        file_put_contents($file, json_encode($hits), LOCK_EX);
        return true;
    }
}
