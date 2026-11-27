<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** The intake form is missing a required answer (P3). */
final class IntakeIncomplete extends ApiError
{
    public const CODE = 'greenlight_intake_incomplete';

    public const STATUS = 409;

    public const DESCRIPTION = 'The intake form is missing a required answer';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_intake_incomplete');
    }
}
