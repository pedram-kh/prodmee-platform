<?php

namespace App\Domain\Tenancy\Exceptions;

use App\Support\Api\ApiError;

/** The invitation was already accepted or revoked */
final class InvitationClosed extends ApiError
{
    public const CODE = 'invitation_closed';

    public const STATUS = 409;

    public const DESCRIPTION = 'The invitation was already accepted or revoked';

    public function __construct(public readonly string $reason = 'invitation_closed')
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.invitation_closed');
    }
}
