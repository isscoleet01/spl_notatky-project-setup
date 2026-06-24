<?php
namespace App\Gateway;

// Лічильник відвідувань сторінок. Зберігає загальну кількість у файлі,
// а кількість відвідувань поточним користувачем - у cookie.
final class VisitCounter
{
    public function __construct(private string $file)
    {
        $dir = \dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    // Зареєструвати відвідування. Повертає [всього, цим_користувачем].
    public function hit(): array
    {
        $total = $this->incrementTotal();
        $userVisits = (int) ($_COOKIE['visits'] ?? 0) + 1;
        setcookie('visits', (string) $userVisits, [
            'expires'  => time() + 31536000,
            'path'     => '/',
            'samesite' => 'Lax',
        ]);
        return ['total' => $total, 'user' => $userVisits];
    }

    public function total(): int
    {
        return is_file($this->file) ? (int) file_get_contents($this->file) : 0;
    }

    private function incrementTotal(): int
    {
        $fp = fopen($this->file, 'c+');
        if ($fp === false) {
            return 0;
        }
        flock($fp, LOCK_EX);
        $value = (int) stream_get_contents($fp) + 1;
        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, (string) $value);
        flock($fp, LOCK_UN);
        fclose($fp);
        return $value;
    }
}
