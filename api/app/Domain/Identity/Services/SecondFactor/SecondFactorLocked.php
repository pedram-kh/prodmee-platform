<?php

namespace App\Domain\Identity\Services\SecondFactor;

use App\Support\Api\ApiError;

/** Five wrong codes in a row lock the second factor for 15 minutes (P1-07, D5, C1). */
final class SecondFactorLocked extends ApiError
{
    public const CODE = 'second_factor_locked';

    public const STATUS = 429;

    public const DESCRIPTION = 'Too many wrong codes: the second factor is locked (see Retry-After)';

    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.second_factor_locked');
    }

    public function headers(): array
    {
        return ['Retry-After' => max(1, $this->retryAfter)];
    }
}
