<?php

namespace App\Domain\Identity\Services\SecondFactor;

use App\Support\Api\ApiError;

/** The admin area needs a code from your authenticator app (P1-07, D5). */
final class SecondFactorRequired extends ApiError
{
    public const CODE = 'second_factor_required';

    public const STATUS = 403;

    public const DESCRIPTION = 'The admin area needs a code from your authenticator app';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.second_factor_required');
    }
}
