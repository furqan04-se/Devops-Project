<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Cross-Origin Resource Sharing. Allowed origins come from CORS_ALLOWED_ORIGINS
 * (comma separated, or "*"). Requests from other origins get no CORS headers,
 * so the browser blocks them.
 */
final class Cors
{
    /** @param list<string> $allowedOrigins */
    public function __construct(private readonly array $allowedOrigins)
    {
    }

    public function isPreflight(Request $request): bool
    {
        return $request->method === 'OPTIONS' && $request->header('Access-Control-Request-Method') !== null;
    }

    public function preflight(Request $request): Response
    {
        return $this->apply($request, Response::noContent())
            ->withHeader('Access-Control-Max-Age', '600');
    }

    public function apply(Request $request, Response $response): Response
    {
        $origin = $request->header('Origin');
        $response = $response->withHeader('Vary', 'Origin');
        if ($origin === null || !$this->allows($origin)) {
            return $response;
        }

        return $response
            ->withHeader('Access-Control-Allow-Origin', in_array('*', $this->allowedOrigins, true) ? '*' : $origin)
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
            ->withHeader('Access-Control-Expose-Headers', 'Content-Type');
    }

    public function allows(string $origin): bool
    {
        return in_array('*', $this->allowedOrigins, true) || in_array(rtrim($origin, '/'), $this->allowedOrigins, true);
    }
}
