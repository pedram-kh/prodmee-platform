<?php

namespace App\Domain\Identity\Services\AccountGuard;

use App\Support\Api\ApiError;

/** You cannot disable your own account (P1-07, P10 = A). */
final class CannotDisableSelf extends ApiError
{
    public const CODE = 'cannot_disable_self';

    public const STATUS = 409;

    public const DESCRIPTION = 'You cannot disable your own account';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.cannot_disable_self');
    }
}
