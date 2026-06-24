<?php
// API-шлюз і фронтенд-сервер. Єдина точка входу для клієнта (порт 8080).
// Виступає посередником: клієнт <-> шлюз (сесія/cookie) <-> мікросервіси (JWT).
// Вбудований сервер PHP сам віддає наявні статичні файли (assets), решта - через Slim.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . preg_replace('/\?.*$/', '', $_SERVER['REQUEST_URI']);
    if (is_file($file)) {
        return false;
    }
}

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Common\Env;
use App\Common\HttpClient;
use App\Common\I18n;
use App\Common\Logger;
use App\Common\RateLimiter;
use App\Common\ApiResponse;
use App\Gateway\Session;
use App\Gateway\Proxy;
use App\Gateway\VisitCounter;
use Slim\Factory\AppFactory;
use Slim\Views\Twig;
use Slim\Views\TwigMiddleware;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Server\RequestHandlerInterface as Handler;

Env::load(__DIR__ . '/../../.env');
Session::start();

$root      = __DIR__ . '/../..';
$authUrl   = Env::get('AUTH_SERVICE_URL', 'http://127.0.0.1:8081');
$notesUrl  = Env::get('NOTES_SERVICE_URL', 'http://127.0.0.1:8082');
$http      = new HttpClient();
$proxy     = new Proxy($http);
$logger    = new Logger($root . '/var/logs/gateway.log');
$limiter   = new RateLimiter($root . '/var/ratelimit');
$counter   = new VisitCounter($root . '/var/visits.count');

$i18n = new I18n($root . '/gateway/locales', 'uk', ['uk', 'en']);
$locale = $i18n->detect($_COOKIE['lang'] ?? null, $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null);

$app = AppFactory::create();
$twig = Twig::create($root . '/gateway/templates', ['cache' => false]);
$app->add(TwigMiddleware::create($app, $twig));
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

// --- Middleware: заголовки безпеки (захист клієнта і сервера) ---
$app->add(function (Request $request, Handler $handler): Response {
    $response = $handler->handle($request);
    return $response
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('X-Frame-Options', 'DENY')
        ->withHeader('Referrer-Policy', 'no-referrer-when-downgrade')
        ->withHeader('X-XSS-Protection', '1; mode=block')
        ->withHeader('Content-Security-Policy',
            // 'unsafe-eval' потрібен браузерному компілятору шаблонів Vue (збірка без bundler).
            "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; "
            . "script-src 'self' 'unsafe-eval'; connect-src 'self'; object-src 'none'; base-uri 'self'");
});

// --- Middleware: захист від CSRF для змінних запитів ---
$app->add(function (Request $request, Handler $handler) use ($logger): Response {
    $method = $request->getMethod();
    $path = $request->getUri()->getPath();
    if (in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'], true) && str_starts_with($path, '/api')) {
        $token = $request->getHeaderLine('X-CSRF-Token');
        if (!hash_equals(Session::csrf(), $token)) {
            $logger->warning('csrf_blocked', ['path' => $path]);
            $response = new \Slim\Psr7\Response();
            return ApiResponse::error($response, 'csrf_failed', 419);
        }
    }
    return $handler->handle($request);
});

$app->addErrorMiddleware((Env::get('APP_ENV') === 'local'), true, true);

// === Головна сторінка: Twig-оболонка, що завантажує Vue-застосунок ===
$app->get('/', function (Request $request, Response $response) use ($twig, $i18n, $locale, $counter, $logger) {
    $visits = $counter->hit();
    $logger->info('page_view', ['user' => Session::user()['id'] ?? null, 'locale' => $locale]);
    $bootstrap = [
        'locale'       => $locale,
        'csrf'         => Session::csrf(),
        'user'         => Session::user(),
        'translations' => $i18n->all(),
        'locales'      => $i18n->supported(),
        'visits'       => $visits,
    ];
    return $twig->render($response, 'app.html.twig', [
        'locale'     => $locale,
        'title'      => $i18n->t('app_title'),
        'bootstrap'  => json_encode($bootstrap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
        'year'       => date('Y'),
    ]);
});

// === Конфігурація для клієнта (стан запуску SPA) ===
$app->get('/api/bootstrap', function (Request $request, Response $response) use ($i18n, $locale, $counter) {
    return ApiResponse::json($response, [
        'locale'       => $locale,
        'csrf'         => Session::csrf(),
        'user'         => Session::user(),
        'translations' => $i18n->all(),
        'locales'      => $i18n->supported(),
        'visits'       => ['total' => $counter->total(), 'user' => (int) ($_COOKIE['visits'] ?? 0)],
    ]);
});

// === Перемикання мови (cookie) ===
$app->post('/api/lang', function (Request $request, Response $response) use ($i18n) {
    $lang = (string) (((array) $request->getParsedBody())['lang'] ?? 'uk');
    if (!in_array($lang, $i18n->supported(), true)) {
        return ApiResponse::error($response, 'unsupported_locale', 422);
    }
    setcookie('lang', $lang, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
    $i18n->setLocale($lang);
    return ApiResponse::json($response, ['locale' => $lang, 'translations' => $i18n->all()]);
});

// === Автентифікація (проксі на auth-сервіс + збереження сесії) ===
$app->post('/api/auth/register', function (Request $request, Response $response) use ($http, $authUrl, $logger) {
    return authProxy($http, $authUrl . '/register', (array) $request->getParsedBody(), $response, $logger);
});
$app->post('/api/auth/login', function (Request $request, Response $response) use ($http, $authUrl, $limiter, $logger) {
    $ip = $request->getServerParams()['REMOTE_ADDR'] ?? '-';
    if (!$limiter->allow("gw-login:$ip", 10, 60)) {
        return ApiResponse::error($response, 'too_many_attempts', 429);
    }
    return authProxy($http, $authUrl . '/login', (array) $request->getParsedBody(), $response, $logger);
});
$app->post('/api/auth/logout', function (Request $request, Response $response) use ($logger) {
    $logger->info('logout', ['user' => Session::user()['id'] ?? null]);
    Session::logout();
    return ApiResponse::json($response, ['ok' => true]);
});
$app->get('/api/auth/me', function (Request $request, Response $response) {
    $user = Session::user();
    return $user === null
        ? ApiResponse::error($response, 'unauthorized', 401)
        : ApiResponse::json($response, $user);
});
$app->put('/api/auth/profile', function (Request $request, Response $response) use ($proxy, $authUrl, $http) {
    $token = Session::token();
    [$status, $data] = $http->request('PUT', $authUrl . '/profile', (array) $request->getParsedBody(),
        $token ? ['Authorization' => "Bearer $token"] : []);
    if ($status === 200 && isset($data['id'])) {
        $_SESSION['user'] = $data;   // оновити профіль у сесії
    }
    return ApiResponse::json($response, $data, $status);
});
$app->get('/api/auth/users', fn(Request $rq, Response $rs) => $proxy->forward($rs, $authUrl, 'GET', '/users'));
$app->put('/api/auth/users/{id}/role', fn(Request $rq, Response $rs, array $a) =>
    $proxy->forward($rs, $authUrl, 'PUT', '/users/' . (int) $a['id'] . '/role', (array) $rq->getParsedBody()));

// === Нотатки (проксі на notes-сервіс) ===
$requireAuth = function (Request $request, Handler $handler): Response {
    if (!Session::isAuthenticated()) {
        return ApiResponse::error(new \Slim\Psr7\Response(), 'unauthorized', 401);
    }
    return $handler->handle($request);
};

$app->group('/api/notes', function (\Slim\Routing\RouteCollectorProxy $group) use ($proxy, $notesUrl) {
    $group->get('', fn(Request $rq, Response $rs) =>
        $proxy->forward($rs, $notesUrl, 'GET', '/notes' . qs($rq)));
    $group->post('', fn(Request $rq, Response $rs) =>
        $proxy->forward($rs, $notesUrl, 'POST', '/notes', (array) $rq->getParsedBody()));
    $group->post('/reorder', fn(Request $rq, Response $rs) =>
        $proxy->forward($rs, $notesUrl, 'POST', '/notes/reorder', (array) $rq->getParsedBody()));
    $group->get('/{id}', fn(Request $rq, Response $rs, array $a) =>
        $proxy->forward($rs, $notesUrl, 'GET', '/notes/' . (int) $a['id']));
    $group->put('/{id}', fn(Request $rq, Response $rs, array $a) =>
        $proxy->forward($rs, $notesUrl, 'PUT', '/notes/' . (int) $a['id'], (array) $rq->getParsedBody()));
    $group->delete('/{id}', fn(Request $rq, Response $rs, array $a) =>
        $proxy->forward($rs, $notesUrl, 'DELETE', '/notes/' . (int) $a['id']));
    $group->post('/{id}/pin', fn(Request $rq, Response $rs, array $a) =>
        $proxy->forward($rs, $notesUrl, 'POST', '/notes/' . (int) $a['id'] . '/pin'));
    $group->post('/{id}/done', fn(Request $rq, Response $rs, array $a) =>
        $proxy->forward($rs, $notesUrl, 'POST', '/notes/' . (int) $a['id'] . '/done'));
    $group->post('/{id}/convert', fn(Request $rq, Response $rs, array $a) =>
        $proxy->forward($rs, $notesUrl, 'POST', '/notes/' . (int) $a['id'] . '/convert'));
    $group->post('/{id}/attachments', fn(Request $rq, Response $rs, array $a) =>
        uploadProxy($rq, $rs, $notesUrl, (int) $a['id']));
})->add($requireAuth);

// === Журнал дій (тільки адміністратор) ===
$app->get('/api/admin/logs', function (Request $request, Response $response) use ($logger, $root) {
    $user = Session::user();
    if (($user['role'] ?? '') !== 'admin') {
        return ApiResponse::error($response, 'forbidden', 403);
    }
    $gw = (new Logger($root . '/var/logs/gateway.log'))->tail(60);
    $auth = (new Logger($root . '/var/logs/auth.log'))->tail(60);
    $notes = (new Logger($root . '/var/logs/notes.log'))->tail(60);
    $all = array_merge($gw, $auth, $notes);
    usort($all, fn($x, $y) => strcmp($y['time'] ?? '', $x['time'] ?? ''));
    return ApiResponse::json($response, ['logs' => array_slice($all, 0, 100)]);
});

// === Видача вкладень (файли користувача) ===
$app->get('/uploads/{user}/{file}', function (Request $request, Response $response, array $args) use ($root) {
    $sessionUser = Session::user();
    if ($sessionUser === null || (int) $args['user'] !== (int) $sessionUser['id']) {
        return $response->withStatus(403);
    }
    $path = $root . '/var/uploads/' . (int) $args['user'] . '/' . basename($args['file']);
    if (!is_file($path)) {
        return $response->withStatus(404);
    }
    $response->getBody()->write((string) file_get_contents($path));
    return $response->withHeader('Content-Type', mime_content_type($path) ?: 'application/octet-stream');
});

// --- Допоміжні функції ---

function qs(Request $request): string
{
    $q = $request->getUri()->getQuery();
    return $q === '' ? '' : '?' . $q;
}

function authProxy(HttpClient $http, string $url, array $body, Response $response, Logger $logger): Response
{
    [$status, $data] = $http->request('POST', $url, $body);
    if (($status === 200 || $status === 201) && isset($data['token'], $data['user'])) {
        Session::login($data['token'], $data['user']);
        $logger->info('session_started', ['user' => $data['user']['id']]);
        // Токен не повертаємо клієнту - він зберігається у сесії.
        return ApiResponse::json($response, ['user' => $data['user']], $status);
    }
    return ApiResponse::json($response, $data, $status);
}

function uploadProxy(Request $request, Response $response, string $notesUrl, int $noteId): Response
{
    $files = $request->getUploadedFiles();
    $file = $files['file'] ?? null;
    if (!$file instanceof \Psr\Http\Message\UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
        return ApiResponse::error($response, 'no_file', 422);
    }
    $tmp = sys_get_temp_dir() . '/' . bin2hex(random_bytes(6));
    $file->moveTo($tmp);
    $token = Session::token();
    $http = new HttpClient();
    [$status, $data] = $http->upload(
        $notesUrl . '/notes/' . $noteId . '/attachments',
        $tmp,
        $file->getClientFilename() ?? 'file',
        $file->getClientMediaType() ?? 'application/octet-stream',
        $token ? ['Authorization' => "Bearer $token"] : []
    );
    @unlink($tmp);
    return ApiResponse::json($response, $data, $status);
}

$app->run();
