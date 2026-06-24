<?php
namespace App\Gateway;

use App\Common\HttpClient;
use App\Common\ApiResponse;
use Psr\Http\Message\ResponseInterface as Response;

// Посередник між клієнтом і мікросервісами. Додає токен із сесії до запиту,
// клієнт працює лише зі шлюзом і не звертається до сервісів напряму.
final class Proxy
{
    public function __construct(private HttpClient $http)
    {
    }

    // Переслати запит на сервіс, повернувши JSON-відповідь клієнту.
    public function forward(Response $response, string $serviceUrl, string $method, string $path, ?array $body = null): Response
    {
        $headers = [];
        $token = Session::token();
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        [$status, $data] = $this->http->request($method, $serviceUrl . $path, $body, $headers);
        return ApiResponse::json($response, $data, $status);
    }
}
