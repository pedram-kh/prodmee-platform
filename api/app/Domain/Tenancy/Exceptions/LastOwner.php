<?php

namespace App\Domain\Tenancy\Exceptions;

use App\Support\Api\ApiError;

/** The change would leave the company with no active owner (D4). */
final class LastOwner extends ApiError
{
    public const CODE = 'last_owner';

    public const STATUS = 409;

    public const DESCRIPTION = 'A company needs at least one active owner';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.last_owner');
    }
}
