<?php

declare(strict_types=1);

namespace App;

/** Runtime configuration, read from environment variables (see .env.example). */
final class Config
{
    /** @param list<string> $corsOrigins */
    public function __construct(
        public readonly string $mlServiceUrl = 'http://ml-service:5000',
        public readonly string $dbDsn = 'sqlite:/var/www/storage/app.sqlite',
        public readonly array $corsOrigins = ['http://localhost:8080', 'http://localhost:4200'],
        public readonly string $recordsCsv = __DIR__ . '/../data/records.csv',
        public readonly int $tokenTtlSeconds = 86400,
        public readonly int $mlTimeoutSeconds = 30,
        public readonly string $version = '1.0.0',
    ) {
    }

    public static function fromEnv(): self
    {
        $d = new self();
        $origins = self::env('CORS_ALLOWED_ORIGINS');

        return new self(
            rtrim(self::env('ML_SERVICE_URL') ?? $d->mlServiceUrl, '/'),
            self::env('DB_DSN') ?? $d->dbDsn,
            $origins === null ? $d->corsOrigins : array_values(array_filter(array_map(
                static fn (string $o): string => rtrim(trim($o), '/'),
                explode(',', $origins),
            ), static fn (string $o): bool => $o !== '')),
            self::env('RECORDS_CSV') ?? $d->recordsCsv,
            (int) (self::env('TOKEN_TTL_SECONDS') ?? $d->tokenTtlSeconds),
            (int) (self::env('ML_TIMEOUT_SECONDS') ?? $d->mlTimeoutSeconds),
            self::env('APP_VERSION') ?? $d->version,
        );
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? null : $value;
    }
}
