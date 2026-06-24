<?php
namespace App\Notes;

// Початкове наповнення дашборда при першому вході користувача.
// Створює основні щоденники: Перемог, Вдячності, Задач, Ідей, Покупок.
final class Seeder
{
    private const STARTERS = [
        ['category' => 'victories', 'type' => 'note', 'color' => '#ffe0e6',
         'title' => 'Щоденник перемог', 'content' => 'Записуй сюди свої щоденні досягнення - великі й малі.'],
        ['category' => 'gratitude', 'type' => 'note', 'color' => '#e6f7d9',
         'title' => 'Щоденник вдячності', 'content' => 'За що ти вдячний сьогодні?'],
        ['category' => 'ideas', 'type' => 'note', 'color' => '#e0f0ff',
         'title' => 'Ідеї', 'content' => 'Місце для думок, що приходять несподівано.'],
        ['category' => 'shopping', 'type' => 'task', 'color' => '#fff3cd',
         'title' => 'Список покупок', 'content' => 'Хліб, молоко, каву.'],
        ['category' => 'tasks', 'type' => 'task', 'color' => '#f0e6ff',
         'title' => 'Перша задача', 'content' => 'Спробуй перетягнути цю картку або познач її виконаною.'],
    ];

    public function __construct(private NoteRepository $notes)
    {
    }

    public function seedIfEmpty(int $userId): void
    {
        if ($this->notes->hasNotes($userId)) {
            return;
        }
        foreach (self::STARTERS as $starter) {
            $this->notes->create($userId, $starter + ['tags' => 'демо']);
        }
    }
}
