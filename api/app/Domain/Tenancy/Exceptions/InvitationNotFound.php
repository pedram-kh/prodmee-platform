<?php

namespace App\Domain\Tenancy\Exceptions;

use App\Support\Api\ApiError;

/** The invitation link is not valid (same answer for unknown, expired, used, revoked or no longer authorised) */
final class InvitationNotFound extends ApiError
{
    public const CODE = 'invitation_not_found';

    public const STATUS = 404;

    public const DESCRIPTION = 'The invitation link is not valid (same answer for unknown, expired, used, revoked or no longer authorised)';

    public function __construct(public readonly string $reason = 'invitation_not_found')
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.invitation_not_found');
    }
}
