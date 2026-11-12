<?php

namespace App\Domain\Tenancy\Exceptions;

use App\Support\Api\ApiError;

/**
 * One answer for a missing, malformed, unknown, not-a-member, disabled-membership or
 * suspended-company X-Company (P12 = A). The reason is logged, never returned.
 */
final class CompanyAccessDenied extends ApiError
{
    public const CODE = 'company_access_denied';

    public const STATUS = 403;

    public const DESCRIPTION = 'No access to the company named in X-Company (same answer for every reason)';

    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.company_access_denied');
    }
}
