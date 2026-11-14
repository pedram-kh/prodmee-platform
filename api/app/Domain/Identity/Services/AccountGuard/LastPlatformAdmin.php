<?php

namespace App\Domain\Identity\Services\AccountGuard;

use App\Support\Api\ApiError;

/** The last active platform admin cannot be disabled (P1-07, P10 = A). */
final class LastPlatformAdmin extends ApiError
{
    public const CODE = 'last_platform_admin';

    public const STATUS = 409;

    public const DESCRIPTION = 'The last active platform admin cannot be disabled';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.last_platform_admin');
    }
}
