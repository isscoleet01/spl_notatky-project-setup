<?php
// Мікросервіс нотаток (notes-service). Власний порт і власна БД notes.db.
require_once __DIR__ . '/../../../vendor/autoload.php';

use App\Common\Env;
use App\Common\Database;
use App\Common\Crypto;
use App\Common\Jwt;
use App\Common\Cache;
use App\Common\Logger;
use App\Common\ApiResponse;
use App\Notes\NoteRepository;
use App\Notes\Seeder;
use App\Notes\NotesController;
use Slim\Factory\AppFactory;

Env::load(__DIR__ . '/../../../.env');

$db = new Database(__DIR__ . '/../data/notes.db');
$crypto = new Crypto(Env::get('APP_SECRET', 'dev-secret'));
$jwt = new Jwt(Env::get('JWT_SECRET', 'dev-secret'));
$cache = new Cache(__DIR__ . '/../../../var/cache');
$logger = new Logger(__DIR__ . '/../../../var/logs/notes.log');

$repo = new NoteRepository($db, $crypto);
$seeder = new Seeder($repo);
$controller = new NotesController($repo, $seeder, $jwt, $cache, $logger, __DIR__ . '/../../../var/uploads');

$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();
$app->addErrorMiddleware((Env::get('APP_ENV') === 'local'), true, true);

$app->get('/health', fn($req, $res) => ApiResponse::json($res, ['service' => 'notes', 'status' => 'ok']));

$app->get('/notes', [$controller, 'list']);
$app->post('/notes', [$controller, 'create']);
$app->post('/notes/reorder', [$controller, 'reorder']);
$app->get('/notes/{id}', [$controller, 'show']);
$app->put('/notes/{id}', [$controller, 'update']);
$app->delete('/notes/{id}', [$controller, 'delete']);
$app->post('/notes/{id}/pin', [$controller, 'pin']);
$app->post('/notes/{id}/done', [$controller, 'done']);
$app->post('/notes/{id}/convert', [$controller, 'convert']);
$app->post('/notes/{id}/attachments', [$controller, 'upload']);

$app->run();
