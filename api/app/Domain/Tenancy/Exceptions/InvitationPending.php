<?php

namespace App\Domain\Tenancy\Exceptions;

use App\Support\Api\ApiError;

/** A live invitation for this email already exists; resend it instead */
final class InvitationPending extends ApiError
{
    public const CODE = 'invitation_pending';

    public const STATUS = 409;

    public const DESCRIPTION = 'A live invitation for this email already exists; resend it instead';

    public function __construct(public readonly string $reason = 'invitation_pending')
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.invitation_pending');
    }
}
