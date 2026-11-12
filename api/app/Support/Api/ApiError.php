<?php

namespace App\Support\Api;

use RuntimeException;

/**
 * An API error with a stable machine-readable code (04-API-DESIGN, "Errors"). Rendered by
 * ErrorRenderer as {"error": {"code", "message"}}; the message is translated from
 * lang/<locale>/<messageKey>.
 */
class ApiError extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        public readonly string $messageKey,
    ) {
        parent::__construct($errorCode);
    }

    /** @return array<string, string|int> extra response headers (for example Retry-After) */
    public function headers(): array
    {
        return [];
    }
}
