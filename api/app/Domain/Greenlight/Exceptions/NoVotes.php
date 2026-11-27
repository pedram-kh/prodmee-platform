<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** Nobody has voted yet (P3). */
final class NoVotes extends ApiError
{
    public const CODE = 'greenlight_no_votes';

    public const STATUS = 409;

    public const DESCRIPTION = 'Nobody has voted yet';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_no_votes');
    }
}
