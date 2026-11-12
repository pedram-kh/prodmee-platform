<?php

namespace App\Domain\Tenancy\Exceptions;

use App\Support\Api\ApiError;

/** The email belongs to a disabled member of this company; enable them instead */
final class MemberDisabled extends ApiError
{
    public const CODE = 'member_disabled';

    public const STATUS = 409;

    public const DESCRIPTION = 'The email belongs to a disabled member of this company; enable them instead';

    public function __construct(public readonly string $reason = 'member_disabled')
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.member_disabled');
    }
}
