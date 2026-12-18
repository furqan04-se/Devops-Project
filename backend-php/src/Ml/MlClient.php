<?php

declare(strict_types=1);

namespace App\Ml;

/** Client for the Python ML inference microservice. */
interface MlClient
{
    /**
     * @param array<string, mixed>|null $payload
     * @return array{status: int, body: array<mixed>}
     */
    public function request(string $method, string $path, ?array $payload = null): array;
}
