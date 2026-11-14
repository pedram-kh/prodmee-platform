<?php

namespace App\Domain\Identity\Services\SecondFactor;

use App\Support\Api\ApiError;

/** The second factor is already set up (P1-07, D5). */
final class AlreadyEnrolled extends ApiError
{
    public const CODE = 'second_factor_enrolled';

    public const STATUS = 409;

    public const DESCRIPTION = 'The second factor is already set up';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.second_factor_enrolled');
    }
}
