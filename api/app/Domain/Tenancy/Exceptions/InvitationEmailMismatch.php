<?php

namespace App\Domain\Tenancy\Exceptions;

use App\Support\Api\ApiError;

/** The invitation was sent to a different email than the signed-in account */
final class InvitationEmailMismatch extends ApiError
{
    public const CODE = 'invitation_email_mismatch';

    public const STATUS = 403;

    public const DESCRIPTION = 'The invitation was sent to a different email than the signed-in account';

    public function __construct(public readonly string $reason = 'invitation_email_mismatch')
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.invitation_email_mismatch');
    }
}
