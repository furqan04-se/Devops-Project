<?php

declare(strict_types=1);

namespace App\Ml;

/** Calls the Flask ML service over the internal Docker network (default http://ml-service:5000). */
final class HttpMlClient implements MlClient
{
    public function __construct(private readonly string $baseUrl, private readonly int $timeoutSeconds = 30)
    {
    }

    public function request(string $method, string $path, ?array $payload = null): array
    {
        $url = $this->baseUrl . $path;
        $ch = curl_init($url);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method === '' ? 'GET' : $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
        ];
        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = (string) json_encode($payload, JSON_PRESERVE_ZERO_FRACTION);
        }
        curl_setopt_array($ch, $options);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $status === 0) {
            throw new MlUnavailableException('ML service unreachable: ' . $error);
        }
        $body = json_decode($raw, true);

        return ['status' => $status, 'body' => is_array($body) ? $body : ['error' => 'Invalid ML response']];
    }
}
