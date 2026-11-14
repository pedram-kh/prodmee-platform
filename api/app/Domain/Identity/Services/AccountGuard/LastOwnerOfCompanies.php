<?php

namespace App\Domain\Identity\Services\AccountGuard;

use App\Support\Api\ApiError;

/** The account is the last active owner of a company (P1-07, P10 = A). */
final class LastOwnerOfCompanies extends ApiError
{
    public const CODE = 'last_owner';

    public const STATUS = 409;

    public const DESCRIPTION = 'The account is the last active owner of a company';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.last_owner_account');
    }
}
