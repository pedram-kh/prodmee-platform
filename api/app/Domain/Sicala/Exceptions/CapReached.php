<?php

namespace App\Domain\Sicala\Exceptions;

use App\Support\Api\ApiError;

/** The monthly Sícala budget is used up */
final class CapReached extends ApiError
{
    public const CODE = 'sicala_cap_reached';

    public const STATUS = 422;

    public const DESCRIPTION = 'The monthly Sícala budget is used up';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.sicala_cap_reached');
    }
}
