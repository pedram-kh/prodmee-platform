<?php

namespace App\Domain\Identity\Services\SecondFactor;

use App\Support\Api\ApiError;

/** This action needs a code entered in the last 15 minutes (P1-07, D5). */
final class SecondFactorStale extends ApiError
{
    public const CODE = 'second_factor_stale';

    public const STATUS = 403;

    public const DESCRIPTION = 'This action needs a code entered in the last 15 minutes';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.second_factor_stale');
    }
}
