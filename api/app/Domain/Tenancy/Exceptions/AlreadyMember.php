<?php

namespace App\Domain\Tenancy\Exceptions;

use App\Support\Api\ApiError;

/** The email belongs to an active member of this company */
final class AlreadyMember extends ApiError
{
    public const CODE = 'already_member';

    public const STATUS = 409;

    public const DESCRIPTION = 'The email belongs to an active member of this company';

    public function __construct(public readonly string $reason = 'already_member')
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.already_member');
    }
}
