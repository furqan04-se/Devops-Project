<?php

declare(strict_types=1);

namespace App;

use App\Auth\AuthService;
use App\Controllers\AuthController;
use App\Controllers\PredictionController;
use App\Controllers\RecordController;
use App\Http\Cors;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Ml\HttpMlClient;
use App\Ml\MlClient;
use App\Records\RecordRepository;
use PDO;
use Throwable;

/** HTTP kernel: wires dependencies, applies CORS and dispatches routes. */
final class App
{
    private readonly Router $router;
    private readonly Cors $cors;

    public function __construct(private readonly Config $config, PDO $db, MlClient $ml)
    {
        $this->cors = new Cors($config->corsOrigins);
        $records = new RecordRepository($config->recordsCsv);
        $auth = new AuthController(new AuthService($db, $config->tokenTtlSeconds));
        $recordCtl = new RecordController($records);
        $predictions = new PredictionController($ml, $db, $auth, $records);

        $r = new Router();
        $r->add('GET', '/', fn (): Response => Response::json([
            'service' => 'backend-php',
            'version' => $config->version,
            'endpoints' => ['/health', '/auth/register', '/auth/login', '/auth/me', '/records', '/records/{id}',
                '/predict', '/predictions', '/predictions/{id}', '/insights'],
        ]));
        $r->add('GET', '/health', function () use ($predictions, $config): Response {
            $ml = $predictions->mlHealth();

            return Response::json([
                'status' => $ml['reachable'] ? 'ok' : 'degraded',
                'service' => 'backend-php',
                'version' => $config->version,
                'php' => PHP_VERSION,
                'ml_service' => $ml['reachable'] ? 'up' : 'down',
                'ml_features' => $ml['detail']['features'] ?? null,
            ]);
        });
        $r->add('POST', '/auth/register', fn (Request $q): Response => $auth->register($q));
        $r->add('POST', '/auth/login', fn (Request $q): Response => $auth->login($q));
        $r->add('GET', '/auth/me', fn (Request $q): Response => $auth->me($q));
        $r->add('POST', '/auth/logout', fn (Request $q): Response => $auth->logout($q));
        $r->add('GET', '/records', fn (Request $q): Response => $recordCtl->index($q));
        $r->add('GET', '/records/{id}', fn (Request $q, array $p): Response => $recordCtl->show($q, $p));
        $r->add('POST', '/predict', fn (Request $q): Response => $predictions->predict($q));
        $r->add('GET', '/predictions', fn (Request $q): Response => $predictions->history($q));
        $r->add('GET', '/predictions/{id}', fn (Request $q, array $p): Response => $predictions->show($q, $p));
        $r->add('GET', '/insights', fn (Request $q): Response => $predictions->insights($q));
        $this->router = $r;
    }

    public static function fromEnvironment(): self
    {
        $config = Config::fromEnv();

        return new self($config, Database::connect($config->dbDsn), new HttpMlClient($config->mlServiceUrl, $config->mlTimeoutSeconds));
    }

    public function handle(Request $request): Response
    {
        // Same routes are reachable with or without an /api prefix
        if ($request->path === '/api' || str_starts_with($request->path, '/api/')) {
            $request = $request->withPath(substr($request->path, 4) ?: '/');
        }
        if ($this->cors->isPreflight($request)) {
            return $this->cors->preflight($request);
        }
        try {
            $response = $this->router->dispatch($request);
        } catch (HttpException $e) {
            $response = $e->toResponse();
        } catch (Throwable $e) {
            error_log('Unhandled error: ' . $e);
            $response = Response::error(500, 'Internal server error');
        }

        return $this->cors->apply($request, $response)
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
