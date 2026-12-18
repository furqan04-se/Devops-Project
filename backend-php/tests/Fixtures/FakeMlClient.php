<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Ml\MlClient;
use App\Ml\MlUnavailableException;

/** In-memory stand-in for the Flask ML service. */
final class FakeMlClient implements MlClient
{
    /** @var list<array{method: string, path: string, payload: array<string, mixed>|null}> */
    public array $calls = [];
    public bool $down = false;

    public function request(string $method, string $path, ?array $payload = null): array
    {
        $this->calls[] = ['method' => $method, 'path' => $path, 'payload' => $payload];
        if ($this->down) {
            throw new MlUnavailableException('down');
        }

        return match ($path) {
            '/health' => ['status' => 200, 'body' => ['status' => 'ok', 'features' => 22]],
            '/insights' => ['status' => 200, 'body' => ['groups' => [], 'model' => ['accuracy' => 0.96]]],
            '/predict' => ['status' => 200, 'body' => [
                'prediction' => 0,
                'label' => 'neutral or dissatisfied',
                'probabilities' => [0.8, 0.2],
                'counterfactual' => ['status' => 'found', 'changes' => []],
            ]],
            default => ['status' => 404, 'body' => ['error' => 'not found']],
        };
    }
}
