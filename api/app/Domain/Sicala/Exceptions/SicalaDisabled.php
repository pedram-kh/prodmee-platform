<?php

namespace App\Domain\Sicala\Exceptions;

use App\Support\Api\ApiError;

/** Sícala is turned off for this company */
final class SicalaDisabled extends ApiError
{
    public const CODE = 'sicala_disabled';

    public const STATUS = 403;

    public const DESCRIPTION = 'Sícala is turned off for this company';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.sicala_disabled');
    }
}
