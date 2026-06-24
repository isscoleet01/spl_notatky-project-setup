<?php
namespace App\Notes;

use App\Common\Database;
use App\Common\Crypto;

// Доступ до нотаток і задач. Вміст нотатки шифрується перед збереженням (at-rest).
final class NoteRepository
{
    public function __construct(private Database $db, private Crypto $crypto)
    {
        $this->migrate();
    }

    private function migrate(): void
    {
        $this->db->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS notes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                type TEXT NOT NULL DEFAULT 'note',
                title TEXT NOT NULL DEFAULT '',
                content TEXT NOT NULL DEFAULT '',
                category TEXT NOT NULL DEFAULT 'general',
                tags TEXT NOT NULL DEFAULT '',
                color TEXT NOT NULL DEFAULT '#fff7d6',
                pinned INTEGER NOT NULL DEFAULT 0,
                done INTEGER NOT NULL DEFAULT 0,
                position INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now'))
            )
            SQL);
        $this->db->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                note_id INTEGER NOT NULL,
                filename TEXT NOT NULL,
                original_name TEXT NOT NULL,
                mime TEXT NOT NULL,
                size INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
            )
            SQL);
    }

    // Список нотаток користувача з фільтрами: категорія, тег, пошук.
    public function all(int $userId, array $filters = []): array
    {
        $sql = 'SELECT * FROM notes WHERE user_id = ?';
        $params = [$userId];
        if (!empty($filters['category'])) {
            $sql .= ' AND category = ?';
            $params[] = $filters['category'];
        }
        if (!empty($filters['tag'])) {
            $sql .= ' AND tags LIKE ?';
            $params[] = '%' . $filters['tag'] . '%';
        }
        if (!empty($filters['type'])) {
            $sql .= ' AND type = ?';
            $params[] = $filters['type'];
        }
        $sql .= ' ORDER BY pinned DESC, position ASC, id DESC';
        $rows = $this->db->select($sql, $params);

        $query = mb_strtolower(trim($filters['q'] ?? ''));
        $result = [];
        foreach ($rows as $row) {
            $note = $this->present($row);
            // Пошук виконується вже над розшифрованим вмістом.
            if ($query !== '') {
                $hay = mb_strtolower($note['title'] . ' ' . $note['content'] . ' ' . $note['tags']);
                if (!str_contains($hay, $query)) {
                    continue;
                }
            }
            $result[] = $note;
        }
        return $result;
    }

    public function find(int $userId, int $id): ?array
    {
        $row = $this->db->selectOne('SELECT * FROM notes WHERE id = ? AND user_id = ?', [$id, $userId]);
        return $row === null ? null : $this->present($row);
    }

    public function create(int $userId, array $data): array
    {
        $position = (int) ($this->db->selectOne(
            'SELECT COALESCE(MAX(position), 0) + 1 AS p FROM notes WHERE user_id = ?',
            [$userId]
        )['p'] ?? 1);

        $id = $this->db->insert(
            'INSERT INTO notes (user_id, type, title, content, category, tags, color, position)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $data['type'] ?? 'note',
                $data['title'] ?? '',
                $this->crypto->encrypt($data['content'] ?? ''),
                $data['category'] ?? 'general',
                $this->normalizeTags($data['tags'] ?? ''),
                $data['color'] ?? '#fff7d6',
                $position,
            ]
        );
        return $this->find($userId, $id);
    }

    public function update(int $userId, int $id, array $data): ?array
    {
        if ($this->find($userId, $id) === null) {
            return null;
        }
        $this->db->execute(
            'UPDATE notes SET title = ?, content = ?, category = ?, tags = ?, color = ?, type = ?,
             updated_at = datetime(\'now\') WHERE id = ? AND user_id = ?',
            [
                $data['title'] ?? '',
                $this->crypto->encrypt($data['content'] ?? ''),
                $data['category'] ?? 'general',
                $this->normalizeTags($data['tags'] ?? ''),
                $data['color'] ?? '#fff7d6',
                $data['type'] ?? 'note',
                $id,
                $userId,
            ]
        );
        return $this->find($userId, $id);
    }

    public function delete(int $userId, int $id): bool
    {
        $note = $this->find($userId, $id);
        if ($note === null) {
            return false;
        }
        $this->db->execute('DELETE FROM attachments WHERE note_id = ?', [$id]);
        $this->db->execute('DELETE FROM notes WHERE id = ? AND user_id = ?', [$id, $userId]);
        return true;
    }

    public function togglePin(int $userId, int $id): ?array
    {
        $this->db->execute(
            'UPDATE notes SET pinned = CASE pinned WHEN 1 THEN 0 ELSE 1 END WHERE id = ? AND user_id = ?',
            [$id, $userId]
        );
        return $this->find($userId, $id);
    }

    public function toggleDone(int $userId, int $id): ?array
    {
        $this->db->execute(
            'UPDATE notes SET done = CASE done WHEN 1 THEN 0 ELSE 1 END WHERE id = ? AND user_id = ?',
            [$id, $userId]
        );
        return $this->find($userId, $id);
    }

    // Перетворення нотатки на задачу і навпаки.
    public function convert(int $userId, int $id): ?array
    {
        $note = $this->find($userId, $id);
        if ($note === null) {
            return null;
        }
        $newType = $note['type'] === 'task' ? 'note' : 'task';
        $this->db->execute('UPDATE notes SET type = ?, done = 0 WHERE id = ? AND user_id = ?', [$newType, $id, $userId]);
        return $this->find($userId, $id);
    }

    // Зміна порядку (drag & drop): масив id у новому порядку.
    public function reorder(int $userId, array $orderedIds): void
    {
        $pos = 1;
        foreach ($orderedIds as $id) {
            $this->db->execute(
                'UPDATE notes SET position = ? WHERE id = ? AND user_id = ?',
                [$pos++, (int) $id, $userId]
            );
        }
    }

    public function categoriesWithCount(int $userId): array
    {
        return $this->db->select(
            'SELECT category, COUNT(*) AS count FROM notes WHERE user_id = ? GROUP BY category',
            [$userId]
        );
    }

    public function hasNotes(int $userId): bool
    {
        return $this->db->selectOne('SELECT id FROM notes WHERE user_id = ? LIMIT 1', [$userId]) !== null;
    }

    // --- вкладення (файли / зображення) ---

    public function addAttachment(int $noteId, string $filename, string $original, string $mime, int $size): void
    {
        $this->db->insert(
            'INSERT INTO attachments (note_id, filename, original_name, mime, size) VALUES (?, ?, ?, ?, ?)',
            [$noteId, $filename, $original, $mime, $size]
        );
    }

    public function attachments(int $noteId): array
    {
        return $this->db->select('SELECT * FROM attachments WHERE note_id = ? ORDER BY id', [$noteId]);
    }

    // Перетворення рядка БД у подання для клієнта (з розшифруванням вмісту).
    private function present(array $row): array
    {
        return [
            'id'          => (int) $row['id'],
            'type'        => $row['type'],
            'title'       => $row['title'],
            'content'     => $this->crypto->decrypt($row['content']),
            'category'    => $row['category'],
            'tags'        => $row['tags'],
            'color'       => $row['color'],
            'pinned'      => (bool) $row['pinned'],
            'done'        => (bool) $row['done'],
            'position'    => (int) $row['position'],
            'attachments' => array_map(static fn($a) => [
                'id'   => (int) $a['id'],
                'name' => $a['original_name'],
                'file' => $a['filename'],
                'mime' => $a['mime'],
            ], $this->attachments((int) $row['id'])),
            'created_at'  => $row['created_at'],
            'updated_at'  => $row['updated_at'],
        ];
    }

    private function normalizeTags(string|array $tags): string
    {
        if (is_array($tags)) {
            $tags = implode(',', $tags);
        }
        $parts = array_filter(array_map('trim', explode(',', $tags)));
        return implode(',', $parts);
    }
}
