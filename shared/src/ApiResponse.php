<?php
namespace App\Common;

use Psr\Http\Message\ResponseInterface;

// Допоміжні методи для формування JSON-відповідей у Slim.
final class ApiResponse
{
    public static function json(ResponseInterface $response, array $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }

    public static function error(ResponseInterface $response, string $message, int $status = 400): ResponseInterface
    {
        return self::json($response, ['error' => $message], $status);
    }
}
