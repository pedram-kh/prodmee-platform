<?php

namespace App\Support\Api;

/**
 * 429 rate_limited raised by an action rather than by the throttle middleware (P1-02: invitation
 * limits are checked after the membership check, keyed by company). Same body and Retry-After as
 * the middleware's 429.
 */
final class RateLimited extends ApiError
{
    public const CODE = 'rate_limited';

    public const STATUS = 429;

    public const DESCRIPTION = 'Too many requests (see Retry-After)';

    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.rate_limited');
    }

    public function headers(): array
    {
        return ['Retry-After' => max(1, $this->retryAfter)];
    }
}
