<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Http\Cors;
use App\Http\Request;
use App\Http\Response;
use PHPUnit\Framework\TestCase;

final class CorsTest extends TestCase
{
    public function testAllowedOriginIsEchoed(): void
    {
        $cors = new Cors(['http://localhost:8080']);
        $response = $cors->apply(new Request('GET', '/', [], ['Origin' => 'http://localhost:8080']), Response::json([]));
        self::assertSame('http://localhost:8080', $response->header('Access-Control-Allow-Origin'));
        self::assertSame('Origin', $response->header('Vary'));
    }

    public function testDisallowedOriginGetsNoCorsHeaders(): void
    {
        $cors = new Cors(['http://localhost:8080']);
        $response = $cors->apply(new Request('GET', '/', [], ['Origin' => 'https://evil.example']), Response::json([]));
        self::assertNull($response->header('Access-Control-Allow-Origin'));
    }

    public function testWildcard(): void
    {
        $cors = new Cors(['*']);
        $response = $cors->apply(new Request('GET', '/', [], ['Origin' => 'http://1.2.3.4']), Response::json([]));
        self::assertSame('*', $response->header('Access-Control-Allow-Origin'));
    }

    public function testPreflightDetection(): void
    {
        $cors = new Cors(['http://localhost:4200']);
        $request = new Request('OPTIONS', '/predict', [], [
            'Origin' => 'http://localhost:4200',
            'Access-Control-Request-Method' => 'POST',
        ]);
        self::assertTrue($cors->isPreflight($request));
        $response = $cors->preflight($request);
        self::assertSame(204, $response->status);
        self::assertStringContainsString('Authorization', (string) $response->header('Access-Control-Allow-Headers'));
    }
}
