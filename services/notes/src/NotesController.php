<?php
namespace App\Notes;

use App\Common\ApiResponse;
use App\Common\Jwt;
use App\Common\Cache;
use App\Common\Logger;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\UploadedFileInterface;

// Контролер нотаток і задач. Кешує списки, шифрує вміст, обробляє вкладення.
final class NotesController
{
    private const ALLOWED_MIME = [
        'image/png', 'image/jpeg', 'image/gif', 'image/webp',
        'application/pdf', 'text/plain',
    ];
    private const MAX_SIZE = 5_242_880; // 5 МБ

    public function __construct(
        private NoteRepository $notes,
        private Seeder $seeder,
        private Jwt $jwt,
        private Cache $cache,
        private Logger $logger,
        private string $uploadDir
    ) {
    }

    public function list(Request $request, Response $response): Response
    {
        $userId = $this->user($request);
        if ($userId === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        // Основні щоденники з'являються при першому вході.
        $this->seeder->seedIfEmpty($userId);

        $q = $request->getQueryParams();
        $filters = [
            'category' => $q['category'] ?? null,
            'tag'      => $q['tag'] ?? null,
            'q'        => $q['q'] ?? null,
            'type'     => $q['type'] ?? null,
        ];
        // Кешування результатів запиту (TTL 30 с), скидається після будь-якої зміни.
        $key = 'notes:' . $userId . ':' . md5(json_encode($filters));
        $notes = $this->cache->tagged("notes:$userId", $key, 30, fn() => $this->notes->all($userId, $filters));

        return ApiResponse::json($response, [
            'notes'      => $notes,
            'categories' => $this->notes->categoriesWithCount($userId),
        ]);
    }

    public function show(Request $request, Response $response, array $args): Response
    {
        $userId = $this->user($request);
        if ($userId === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        $note = $this->notes->find($userId, (int) $args['id']);
        return $note === null
            ? ApiResponse::error($response, 'not_found', 404)
            : ApiResponse::json($response, $note);
    }

    public function create(Request $request, Response $response): Response
    {
        $userId = $this->user($request);
        if ($userId === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        $data = $this->validate((array) $request->getParsedBody());
        if ($data === null) {
            return ApiResponse::error($response, 'invalid_data', 422);
        }
        $note = $this->notes->create($userId, $data);
        $this->after($userId, 'note_created', ['id' => $note['id']]);
        return ApiResponse::json($response, $note, 201);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $userId = $this->user($request);
        if ($userId === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        $data = $this->validate((array) $request->getParsedBody());
        if ($data === null) {
            return ApiResponse::error($response, 'invalid_data', 422);
        }
        $note = $this->notes->update($userId, (int) $args['id'], $data);
        if ($note === null) {
            return ApiResponse::error($response, 'not_found', 404);
        }
        $this->after($userId, 'note_updated', ['id' => $note['id']]);
        return ApiResponse::json($response, $note);
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $userId = $this->user($request);
        if ($userId === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        if (!$this->notes->delete($userId, (int) $args['id'])) {
            return ApiResponse::error($response, 'not_found', 404);
        }
        $this->after($userId, 'note_deleted', ['id' => (int) $args['id']]);
        return ApiResponse::json($response, ['ok' => true]);
    }

    public function pin(Request $request, Response $response, array $args): Response
    {
        return $this->mutate($request, $response, fn($u) => $this->notes->togglePin($u, (int) $args['id']), 'note_pinned');
    }

    public function done(Request $request, Response $response, array $args): Response
    {
        return $this->mutate($request, $response, fn($u) => $this->notes->toggleDone($u, (int) $args['id']), 'task_toggled');
    }

    public function convert(Request $request, Response $response, array $args): Response
    {
        return $this->mutate($request, $response, fn($u) => $this->notes->convert($u, (int) $args['id']), 'note_converted');
    }

    public function reorder(Request $request, Response $response): Response
    {
        $userId = $this->user($request);
        if ($userId === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        $ids = (array) (((array) $request->getParsedBody())['order'] ?? []);
        $this->notes->reorder($userId, $ids);
        $this->cache->invalidate("notes:$userId");
        return ApiResponse::json($response, ['ok' => true]);
    }

    public function upload(Request $request, Response $response, array $args): Response
    {
        $userId = $this->user($request);
        if ($userId === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        $noteId = (int) $args['id'];
        if ($this->notes->find($userId, $noteId) === null) {
            return ApiResponse::error($response, 'not_found', 404);
        }
        /** @var UploadedFileInterface[] $files */
        $files = $request->getUploadedFiles();
        $file = $files['file'] ?? null;
        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            return ApiResponse::error($response, 'no_file', 422);
        }
        if ($file->getSize() > self::MAX_SIZE) {
            return ApiResponse::error($response, 'file_too_large', 422);
        }
        $mime = $file->getClientMediaType() ?? '';
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            return ApiResponse::error($response, 'unsupported_type', 422);
        }
        $dir = $this->uploadDir . '/' . $userId;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $ext = pathinfo($file->getClientFilename() ?? 'file', PATHINFO_EXTENSION);
        $name = bin2hex(random_bytes(8)) . ($ext ? '.' . preg_replace('/[^a-z0-9]/i', '', $ext) : '');
        $file->moveTo($dir . '/' . $name);
        $this->notes->addAttachment($noteId, $userId . '/' . $name, $file->getClientFilename() ?? $name, $mime, $file->getSize() ?? 0);
        $this->after($userId, 'attachment_added', ['note' => $noteId]);
        return ApiResponse::json($response, $this->notes->find($userId, $noteId), 201);
    }

    private function mutate(Request $request, Response $response, callable $action, string $event): Response
    {
        $userId = $this->user($request);
        if ($userId === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        $note = $action($userId);
        if ($note === null) {
            return ApiResponse::error($response, 'not_found', 404);
        }
        $this->after($userId, $event, ['id' => $note['id']]);
        return ApiResponse::json($response, $note);
    }

    // Очищення кешу й запис у журнал після зміни даних.
    private function after(int $userId, string $event, array $context): void
    {
        $this->cache->invalidate("notes:$userId");
        $this->logger->info($event, ['user' => $userId] + $context);
    }

    private function validate(array $data): ?array
    {
        $type = in_array($data['type'] ?? 'note', ['note', 'task'], true) ? $data['type'] : 'note';
        $title = trim($data['title'] ?? '');
        $content = (string) ($data['content'] ?? '');
        if ($title === '' && $content === '') {
            return null;
        }
        return [
            'type'     => $type,
            'title'    => mb_substr($title, 0, 200),
            'content'  => $content,
            'category' => preg_replace('/[^a-z_]/', '', strtolower($data['category'] ?? 'general')) ?: 'general',
            'tags'     => $data['tags'] ?? '',
            'color'    => preg_match('/^#[0-9a-f]{6}$/i', $data['color'] ?? '') ? $data['color'] : '#fff7d6',
        ];
    }

    // Перевірка JWT з заголовка Authorization. Повертає id користувача.
    private function user(Request $request): ?int
    {
        $header = $request->getHeaderLine('Authorization');
        if (!str_starts_with($header, 'Bearer ')) {
            return null;
        }
        $claims = $this->jwt->verify(substr($header, 7));
        return $claims === null ? null : (int) $claims['sub'];
    }
}
