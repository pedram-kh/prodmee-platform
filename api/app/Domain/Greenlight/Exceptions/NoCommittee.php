<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** The company has no greenlight committee yet (P3). */
final class NoCommittee extends ApiError
{
    public const CODE = 'greenlight_no_committee';

    public const STATUS = 409;

    public const DESCRIPTION = 'The company has no greenlight committee yet';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_no_committee');
    }
}
