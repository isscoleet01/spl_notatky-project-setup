<?php
namespace App\Common;

// Простий завантажувач змінних оточення з файлу .env.
// Замінює сторонню бібліотеку - демонструє роботу з файлами і конфігурацією.
final class Env
{
    private static bool $loaded = false;

    // Зчитати .env один раз і покласти значення у $_ENV / getenv.
    public static function load(string $path): void
    {
        if (self::$loaded || !is_file($path)) {
            self::$loaded = true;
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            $key = trim($key);
            $value = trim($value, " \t\"'");
            if ($key !== '' && getenv($key) === false) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
            }
        }
        self::$loaded = true;
    }

    // Прочитати значення з оточення зі значенням за замовчуванням.
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);
        return $value === false ? $default : $value;
    }
}
