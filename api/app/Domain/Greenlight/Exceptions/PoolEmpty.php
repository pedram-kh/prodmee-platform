<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** The last person who can vote on an open stage cannot be removed (P3). */
final class PoolEmpty extends ApiError
{
    public const CODE = 'greenlight_pool_empty';

    public const STATUS = 409;

    public const DESCRIPTION = 'The last person who can vote on an open stage cannot be removed';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_pool_empty');
    }
}
