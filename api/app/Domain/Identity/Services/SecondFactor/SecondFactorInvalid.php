<?php

namespace App\Domain\Identity\Services\SecondFactor;

use App\Support\Api\ApiError;

/** The code or recovery code is not valid (P1-07, D5). */
final class SecondFactorInvalid extends ApiError
{
    public const CODE = 'second_factor_invalid';

    public const STATUS = 422;

    public const DESCRIPTION = 'The code or recovery code is not valid';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.second_factor_invalid');
    }
}
