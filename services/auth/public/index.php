<?php
// Мікросервіс автентифікації (auth-service). Працює на власному порту й має власну БД.
require_once __DIR__ . '/../../../vendor/autoload.php';

use App\Common\Env;
use App\Common\Database;
use App\Common\Jwt;
use App\Common\RateLimiter;
use App\Common\Logger;
use App\Auth\UserRepository;
use App\Auth\AuthController;
use Slim\Factory\AppFactory;

Env::load(__DIR__ . '/../../../.env');

$db = new Database(__DIR__ . '/../data/auth.db');
$jwt = new Jwt(Env::get('JWT_SECRET', 'dev-secret'));
$limiter = new RateLimiter(__DIR__ . '/../../../var/ratelimit');
$logger = new Logger(__DIR__ . '/../../../var/logs/auth.log');
$users = new UserRepository($db);
$controller = new AuthController($users, $jwt, $limiter, $logger, (int) Env::get('JWT_TTL', '86400'));

$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();
$app->addErrorMiddleware((Env::get('APP_ENV') === 'local'), true, true);

$app->get('/health', fn($req, $res) => \App\Common\ApiResponse::json($res, ['service' => 'auth', 'status' => 'ok']));

$app->post('/register', [$controller, 'register']);
$app->post('/login', [$controller, 'login']);
$app->get('/me', [$controller, 'me']);
$app->put('/profile', [$controller, 'updateProfile']);
$app->get('/users', [$controller, 'listUsers']);
$app->put('/users/{id}/role', [$controller, 'setRole']);

$app->run();
