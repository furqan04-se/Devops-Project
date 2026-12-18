<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\App;
use App\Config;
use App\Database;
use App\Http\Request;
use App\Http\Response;
use App\Tests\Fixtures\FakeMlClient;
use App\Tests\Fixtures\Payloads;
use PHPUnit\Framework\TestCase;

/** Exercises the full HTTP kernel with an in-memory database and a fake ML service. */
final class ApiTest extends TestCase
{
    private App $app;
    private FakeMlClient $ml;

    protected function setUp(): void
    {
        $this->ml = new FakeMlClient();
        $config = new Config(corsOrigins: ['http://localhost:8080'], recordsCsv: __DIR__ . '/../../data/records.csv');
        $this->app = new App($config, Database::connect('sqlite::memory:'), $this->ml);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $query
     */
    private function call(string $method, string $path, ?array $body = null, ?string $token = null, array $query = []): Response
    {
        $headers = ['Content-Type' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return $this->app->handle(new Request($method, $path, $query, $headers, $body === null ? '' : (string) json_encode($body, JSON_PRESERVE_ZERO_FRACTION)));
    }

    private function registerUser(): string
    {
        $response = $this->call('POST', '/auth/register', ['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret123']);
        self::assertSame(201, $response->status);

        return $response->decoded()['token'];
    }

    public function testHealthReportsMlServiceStatus(): void
    {
        self::assertSame('up', $this->call('GET', '/health')->decoded()['ml_service']);
        $this->ml->down = true;
        $body = $this->call('GET', '/health')->decoded();
        self::assertSame('degraded', $body['status']);
        self::assertSame('down', $body['ml_service']);
    }

    public function testApiPrefixIsAccepted(): void
    {
        self::assertSame(200, $this->call('GET', '/api/health')->status);
    }

    public function testRegisterLoginAndMe(): void
    {
        $this->registerUser();
        $login = $this->call('POST', '/auth/login', ['email' => 'ADA@example.com', 'password' => 'secret123']);
        self::assertSame(200, $login->status);
        $token = $login->decoded()['token'];

        $me = $this->call('GET', '/auth/me', token: $token);
        self::assertSame('ada@example.com', $me->decoded()['user']['email']);

        self::assertSame(204, $this->call('POST', '/auth/logout', token: $token)->status);
        self::assertSame(401, $this->call('GET', '/auth/me', token: $token)->status);
    }

    public function testRegisterValidationAndDuplicates(): void
    {
        $bad = $this->call('POST', '/auth/register', ['name' => '', 'email' => 'nope', 'password' => 'short']);
        self::assertSame(422, $bad->status);
        self::assertArrayHasKey('password', $bad->decoded()['fields']);

        $this->registerUser();
        $dup = $this->call('POST', '/auth/register', ['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret123']);
        self::assertSame(409, $dup->status);
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->registerUser();
        self::assertSame(401, $this->call('POST', '/auth/login', ['email' => 'ada@example.com', 'password' => 'wrong-pass'])->status);
    }

    public function testRecordsListAndDetails(): void
    {
        $list = $this->call('GET', '/records', query: ['limit' => '5'])->decoded();
        self::assertSame(200, $list['total']);
        self::assertCount(5, $list['items']);

        $id = $list['items'][0]['id'];
        $detail = $this->call('GET', '/records/' . $id);
        self::assertSame(200, $detail->status);
        self::assertCount(22, $detail->decoded()['features']);
        self::assertSame(404, $this->call('GET', '/records/999999999')->status);
    }

    public function testAnonymousPredictForwardsToMlWithoutSaving(): void
    {
        $response = $this->call('POST', '/predict', Payloads::valid());
        self::assertSame(200, $response->status);
        $body = $response->decoded();
        self::assertSame(0.2, $body['satisfied_probability']);
        self::assertNull($body['prediction_id']);
        self::assertSame('/predict', $this->ml->calls[0]['path']);
        self::assertSame(Payloads::valid(), $this->ml->calls[0]['payload']);
    }

    public function testAuthenticatedPredictionIsStoredInHistory(): void
    {
        $token = $this->registerUser();
        $predict = $this->call('POST', '/predict', ['record_id' => 70172], $token);
        self::assertSame(200, $predict->status);
        $id = $predict->decoded()['prediction_id'];
        self::assertIsInt($id);

        $history = $this->call('GET', '/predictions', token: $token)->decoded();
        self::assertSame(1, $history['total']);
        self::assertSame(70172, $history['items'][0]['record_id']);

        $detail = $this->call('GET', '/predictions/' . $id, token: $token)->decoded();
        self::assertSame(13, $detail['input']['Age']);
        self::assertSame(401, $this->call('GET', '/predictions')->status);
    }

    public function testInvalidPredictInputNeverReachesMl(): void
    {
        $payload = Payloads::valid();
        unset($payload['Age']);
        $response = $this->call('POST', '/predict', $payload);
        self::assertSame(422, $response->status);
        self::assertSame('missing', $response->decoded()['fields']['Age']);
        self::assertSame([], $this->ml->calls);
        self::assertSame(400, $this->call('POST', '/predict')->status);
    }

    public function testMlOutageReturns502(): void
    {
        $this->ml->down = true;
        self::assertSame(502, $this->call('POST', '/predict', Payloads::valid())->status);
    }

    public function testInvalidTokenOnPredictIsRejected(): void
    {
        self::assertSame(401, $this->call('POST', '/predict', Payloads::valid(), 'bogus')->status);
    }

    public function testCorsHeadersAndPreflight(): void
    {
        $preflight = $this->app->handle(new Request('OPTIONS', '/api/predict', [], [
            'Origin' => 'http://localhost:8080',
            'Access-Control-Request-Method' => 'POST',
        ]));
        self::assertSame(204, $preflight->status);
        self::assertSame('http://localhost:8080', $preflight->header('Access-Control-Allow-Origin'));

        $get = $this->app->handle(new Request('GET', '/records', [], ['Origin' => 'http://localhost:8080']));
        self::assertSame('http://localhost:8080', $get->header('Access-Control-Allow-Origin'));
    }
}
