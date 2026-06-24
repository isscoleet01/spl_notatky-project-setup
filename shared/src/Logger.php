<?php
namespace App\Common;

// Журналювання подій у форматі JSON-рядків (по одному запису на рядок).
// Зберігає логи дій користувачів для аудиту.
final class Logger
{
    public function __construct(private string $file)
    {
        $dir = \dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    public function log(string $level, string $event, array $context = []): void
    {
        $record = [
            'time'  => date('c'),
            'level' => $level,
            'event' => $event,
            'ip'    => $_SERVER['REMOTE_ADDR'] ?? '-',
        ] + $context;
        file_put_contents($this->file, json_encode($record, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    }

    public function info(string $event, array $context = []): void
    {
        $this->log('info', $event, $context);
    }

    public function warning(string $event, array $context = []): void
    {
        $this->log('warning', $event, $context);
    }

    public function error(string $event, array $context = []): void
    {
        $this->log('error', $event, $context);
    }

    // Останні N записів журналу (для адмін-панелі).
    public function tail(int $limit = 100): array
    {
        if (!is_file($this->file)) {
            return [];
        }
        $lines = array_filter(file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        $lines = array_slice($lines, -$limit);
        return array_map(static fn($l) => json_decode($l, true), array_reverse($lines));
    }
}
