<?php
namespace App\Common;

// Мінімальний HTTP-клієнт (на curl) для звернень шлюзу до мікросервісів.
// Шлюз виступає посередником між клієнтом і внутрішніми сервісами.
final class HttpClient
{
    public function __construct(private int $timeout = 5)
    {
    }

    // Виконати запит до сервісу. Повертає [код, тіло(масив)].
    public function request(string $method, string $url, array $body = null, array $headers = []): array
    {
        $ch = curl_init($url);
        $hdr = ['Accept: application/json'];
        foreach ($headers as $name => $value) {
            $hdr[] = "$name: $value";
        }
        $options = [
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body);
            $hdr[] = 'Content-Type: application/json';
        }
        $options[CURLOPT_HTTPHEADER] = $hdr;
        curl_setopt_array($ch, $options);

        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return [503, ['error' => 'service_unavailable', 'detail' => $error]];
        }
        $decoded = json_decode((string) $raw, true);
        return [$code, is_array($decoded) ? $decoded : ['raw' => $raw]];
    }

    // Переслати файл як multipart/form-data (для проксі завантажень).
    public function upload(string $url, string $filePath, string $clientName, string $mime, array $headers = []): array
    {
        $ch = curl_init($url);
        $hdr = ['Accept: application/json'];
        foreach ($headers as $name => $value) {
            $hdr[] = "$name: $value";
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $hdr,
            CURLOPT_POSTFIELDS     => ['file' => new \CURLFile($filePath, $mime, $clientName)],
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) {
            return [503, ['error' => 'service_unavailable']];
        }
        $decoded = json_decode((string) $raw, true);
        return [$code, is_array($decoded) ? $decoded : ['raw' => $raw]];
    }
}
