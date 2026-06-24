<?php
namespace App\Auth;

use App\Common\ApiResponse;
use App\Common\Crypto;
use App\Common\Jwt;
use App\Common\RateLimiter;
use App\Common\Logger;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

// Контролер автентифікації: реєстрація, вхід, профіль, керування ролями.
final class AuthController
{
    public function __construct(
        private UserRepository $users,
        private Jwt $jwt,
        private RateLimiter $limiter,
        private Logger $logger,
        private int $ttl
    ) {
    }

    public function register(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $email = strtolower(trim($data['email'] ?? ''));
        $name = trim($data['name'] ?? '');
        $password = (string) ($data['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ApiResponse::error($response, 'invalid_email', 422);
        }
        if (mb_strlen($name) < 2) {
            return ApiResponse::error($response, 'invalid_name', 422);
        }
        if (strlen($password) < 6) {
            return ApiResponse::error($response, 'weak_password', 422);
        }
        if ($this->users->findByEmail($email) !== null) {
            return ApiResponse::error($response, 'email_taken', 409);
        }

        $id = $this->users->create($email, $name, $password);
        $this->logger->info('user_registered', ['user' => $id, 'email' => $email]);
        $user = $this->users->findById($id);
        return ApiResponse::json($response, $this->authPayload($user), 201);
    }

    public function login(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $email = strtolower(trim($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? '-';

        // Захист від перебору паролів: не більше 5 спроб на хвилину.
        if (!$this->limiter->allow("login:$ip:$email", 5, 60)) {
            $this->logger->warning('login_rate_limited', ['email' => $email]);
            return ApiResponse::error($response, 'too_many_attempts', 429);
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || !Crypto::verifyPassword($password, $user['password_hash'])) {
            $this->logger->warning('login_failed', ['email' => $email]);
            return ApiResponse::error($response, 'invalid_credentials', 401);
        }

        $this->logger->info('login_success', ['user' => $user['id']]);
        return ApiResponse::json($response, $this->authPayload($user));
    }

    public function me(Request $request, Response $response): Response
    {
        $claims = $this->requireAuth($request);
        if ($claims === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        $user = $this->users->findById((int) $claims['sub']);
        if ($user === null) {
            return ApiResponse::error($response, 'not_found', 404);
        }
        return ApiResponse::json($response, UserRepository::publicView($user));
    }

    public function updateProfile(Request $request, Response $response): Response
    {
        $claims = $this->requireAuth($request);
        if ($claims === null) {
            return ApiResponse::error($response, 'unauthorized', 401);
        }
        $data = (array) $request->getParsedBody();
        $id = (int) $claims['sub'];
        $name = trim($data['name'] ?? '');
        $bio = trim($data['bio'] ?? '');
        $locale = in_array($data['locale'] ?? 'uk', ['uk', 'en'], true) ? $data['locale'] : 'uk';

        if (mb_strlen($name) < 2) {
            return ApiResponse::error($response, 'invalid_name', 422);
        }
        $this->users->updateProfile($id, $name, $bio, $locale);
        if (!empty($data['password'])) {
            if (strlen($data['password']) < 6) {
                return ApiResponse::error($response, 'weak_password', 422);
            }
            $this->users->changePassword($id, $data['password']);
        }
        $this->logger->info('profile_updated', ['user' => $id]);
        return ApiResponse::json($response, UserRepository::publicView($this->users->findById($id)));
    }

    // Тільки для адміністратора: список користувачів.
    public function listUsers(Request $request, Response $response): Response
    {
        $claims = $this->requireRole($request, 'admin');
        if ($claims === null) {
            return ApiResponse::error($response, 'forbidden', 403);
        }
        return ApiResponse::json($response, ['users' => $this->users->all()]);
    }

    // Тільки для адміністратора: зміна ролі користувача.
    public function setRole(Request $request, Response $response, array $args): Response
    {
        $claims = $this->requireRole($request, 'admin');
        if ($claims === null) {
            return ApiResponse::error($response, 'forbidden', 403);
        }
        $data = (array) $request->getParsedBody();
        $role = in_array($data['role'] ?? '', ['admin', 'user'], true) ? $data['role'] : null;
        if ($role === null) {
            return ApiResponse::error($response, 'invalid_role', 422);
        }
        $this->users->setRole((int) $args['id'], $role);
        $this->logger->info('role_changed', ['target' => $args['id'], 'role' => $role]);
        return ApiResponse::json($response, ['ok' => true]);
    }

    private function authPayload(array $user): array
    {
        $token = $this->jwt->issue([
            'sub'  => (int) $user['id'],
            'name' => $user['name'],
            'role' => $user['role'],
        ], $this->ttl);
        return ['token' => $token, 'user' => UserRepository::publicView($user)];
    }

    private function requireAuth(Request $request): ?array
    {
        $header = $request->getHeaderLine('Authorization');
        if (!str_starts_with($header, 'Bearer ')) {
            return null;
        }
        return $this->jwt->verify(substr($header, 7));
    }

    private function requireRole(Request $request, string $role): ?array
    {
        $claims = $this->requireAuth($request);
        return ($claims !== null && ($claims['role'] ?? '') === $role) ? $claims : null;
    }
}
