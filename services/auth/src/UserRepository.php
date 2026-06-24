<?php
namespace App\Auth;

use App\Common\Database;
use App\Common\Crypto;

// Доступ до таблиці користувачів. Інкапсулює всі SQL-запити auth-сервісу.
final class UserRepository
{
    public function __construct(private Database $db)
    {
        $this->migrate();
    }

    private function migrate(): void
    {
        $this->db->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'user',
                bio TEXT NOT NULL DEFAULT '',
                avatar TEXT NOT NULL DEFAULT '',
                locale TEXT NOT NULL DEFAULT 'uk',
                created_at TEXT NOT NULL DEFAULT (datetime('now'))
            )
            SQL);
        // Початковий адміністратор для демонстрації рівнів доступу.
        // Перевіряємо за email (а не за роллю) - щоб повторний запуск не дублював запис.
        if ($this->db->selectOne("SELECT id FROM users WHERE email = 'admin@diary.local'") === null) {
            $this->create('admin@diary.local', 'Адміністратор', 'admin1234', 'admin');
        }
    }

    public function findByEmail(string $email): ?array
    {
        return $this->db->selectOne('SELECT * FROM users WHERE email = ?', [$email]);
    }

    public function findById(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public function create(string $email, string $name, string $password, string $role = 'user'): int
    {
        return $this->db->insert(
            'INSERT INTO users (email, name, password_hash, role) VALUES (?, ?, ?, ?)',
            [$email, $name, Crypto::hashPassword($password), $role]
        );
    }

    public function updateProfile(int $id, string $name, string $bio, string $locale): void
    {
        $this->db->execute(
            'UPDATE users SET name = ?, bio = ?, locale = ? WHERE id = ?',
            [$name, $bio, $locale, $id]
        );
    }

    public function updateAvatar(int $id, string $avatar): void
    {
        $this->db->execute('UPDATE users SET avatar = ? WHERE id = ?', [$avatar, $id]);
    }

    public function changePassword(int $id, string $password): void
    {
        $this->db->execute(
            'UPDATE users SET password_hash = ? WHERE id = ?',
            [Crypto::hashPassword($password), $id]
        );
    }

    public function all(): array
    {
        return $this->db->select('SELECT id, email, name, role, created_at FROM users ORDER BY id');
    }

    public function setRole(int $id, string $role): void
    {
        $this->db->execute('UPDATE users SET role = ? WHERE id = ?', [$role, $id]);
    }

    // Публічне подання користувача (без хешу пароля).
    public static function publicView(array $user): array
    {
        return [
            'id'     => (int) $user['id'],
            'email'  => $user['email'],
            'name'   => $user['name'],
            'role'   => $user['role'],
            'bio'    => $user['bio'] ?? '',
            'avatar' => $user['avatar'] ?? '',
            'locale' => $user['locale'] ?? 'uk',
        ];
    }
}
