<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthService;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;

final class AuthController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function register(Request $request): Response
    {
        $data = $this->body($request);
        $user = $this->auth->register(
            self::str($data, 'name'),
            self::str($data, 'email'),
            self::str($data, 'password'),
        );

        return Response::json(['user' => $user, 'token' => $this->auth->issueToken($user['id'])], 201);
    }

    public function login(Request $request): Response
    {
        $data = $this->body($request);
        $user = $this->auth->verifyCredentials(self::str($data, 'email'), self::str($data, 'password'));

        return Response::json(['user' => $user, 'token' => $this->auth->issueToken($user['id'])]);
    }

    public function me(Request $request): Response
    {
        return Response::json(['user' => $this->requireUser($request)]);
    }

    public function logout(Request $request): Response
    {
        $this->requireUser($request);
        $this->auth->revoke((string) $request->bearerToken());

        return Response::noContent();
    }

    /** @return array{id: int, name: string, email: string} */
    public function requireUser(Request $request): array
    {
        return $this->auth->userForToken($request->bearerToken())
            ?? throw new HttpException(401, 'Authentication required');
    }

    /** @return array{id: int, name: string, email: string}|null */
    public function optionalUser(Request $request): ?array
    {
        $token = $request->bearerToken();
        if ($token === null) {
            return null;
        }

        return $this->auth->userForToken($token) ?? throw new HttpException(401, 'Invalid or expired token');
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        return $request->json() ?? throw new HttpException(400, 'Expected a JSON object body');
    }

    /** @param array<string, mixed> $data */
    private static function str(array $data, string $key): string
    {
        return is_scalar($data[$key] ?? null) ? (string) $data[$key] : '';
    }
}
