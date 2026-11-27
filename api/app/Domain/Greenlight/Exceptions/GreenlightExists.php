<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** The project already has a greenlight pipeline (P3). */
final class GreenlightExists extends ApiError
{
    public const CODE = 'greenlight_exists';

    public const STATUS = 409;

    public const DESCRIPTION = 'The project already has a greenlight pipeline';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_exists');
    }
}
