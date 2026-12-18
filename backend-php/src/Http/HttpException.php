<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

/** Thrown by controllers to end a request with a JSON error response. */
final class HttpException extends RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(public readonly int $status, string $message, public readonly array $extra = [])
    {
        parent::__construct($message, $status);
    }

    public function toResponse(): Response
    {
        return Response::error($this->status, $this->getMessage(), $this->extra);
    }
}
