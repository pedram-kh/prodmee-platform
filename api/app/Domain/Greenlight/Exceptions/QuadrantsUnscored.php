<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** All four quadrants must be scored before the vote (P3). */
final class QuadrantsUnscored extends ApiError
{
    public const CODE = 'greenlight_quadrants_unscored';

    public const STATUS = 409;

    public const DESCRIPTION = 'All four quadrants must be scored before the vote';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_quadrants_unscored');
    }
}
