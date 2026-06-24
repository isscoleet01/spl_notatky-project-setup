<?php
namespace App\Common;

// Файловий кеш результатів запитів із часом життя (TTL).
// Зменшує навантаження на БД - сайт стабільніше працює під навантаженням.
final class Cache
{
    public function __construct(private string $dir)
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    // Повернути значення з кешу або обчислити через $producer і зберегти.
    public function remember(string $key, int $ttl, callable $producer): mixed
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }
        $value = $producer();
        $this->set($key, $value, $ttl);
        return $value;
    }

    public function get(string $key): mixed
    {
        $file = $this->file($key);
        if (!is_file($file)) {
            return null;
        }
        $entry = json_decode((string) file_get_contents($file), true);
        if (!is_array($entry) || ($entry['expires'] ?? 0) < time()) {
            @unlink($file);
            return null;
        }
        return $entry['value'];
    }

    public function set(string $key, mixed $value, int $ttl): void
    {
        $file = $this->file($key);
        $entry = ['expires' => time() + $ttl, 'value' => $value];
        file_put_contents($file, json_encode($entry), LOCK_EX);
    }

    // Скинути всі записи кешу за тегом - після зміни даних користувача.
    public function invalidate(string $tag): void
    {
        foreach (glob($this->dir . '/*.cache') ?: [] as $file) {
            $entry = json_decode((string) file_get_contents($file), true);
            if (is_array($entry) && ($entry['tag'] ?? null) === $tag) {
                @unlink($file);
            }
        }
    }

    public function tagged(string $tag, string $key, int $ttl, callable $producer): mixed
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }
        $value = $producer();
        $file = $this->file($key);
        $entry = ['expires' => time() + $ttl, 'value' => $value, 'tag' => $tag];
        file_put_contents($file, json_encode($entry), LOCK_EX);
        return $value;
    }

    private function file(string $key): string
    {
        return $this->dir . '/' . md5($key) . '.cache';
    }
}
