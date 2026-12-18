<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->add('GET', '/records/{id}', fn (Request $r, array $p): Response => Response::json(['id' => $p['id']]));
        $this->router->add('POST', '/predict', fn (): Response => Response::json(['ok' => true]));
    }

    public function testMatchesPathParameters(): void
    {
        $response = $this->router->dispatch(new Request('GET', '/records/42'));
        self::assertSame(200, $response->status);
        self::assertSame(['id' => '42'], $response->decoded());
    }

    public function testTrailingSlashIsAccepted(): void
    {
        self::assertSame(200, $this->router->dispatch(new Request('POST', '/predict/'))->status);
    }

    public function testUnknownPathReturns404(): void
    {
        self::assertSame(404, $this->router->dispatch(new Request('GET', '/nope'))->status);
    }

    public function testWrongMethodReturns405WithAllowHeader(): void
    {
        $response = $this->router->dispatch(new Request('GET', '/predict'));
        self::assertSame(405, $response->status);
        self::assertSame('POST', $response->header('Allow'));
    }
}
