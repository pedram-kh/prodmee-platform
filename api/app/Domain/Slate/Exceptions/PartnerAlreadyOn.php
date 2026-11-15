<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/** That company is already invited to, or co-producing, this project (P2-02 half 2). */
final class PartnerAlreadyOn extends ApiError
{
    public const CODE = 'partner_already_on';

    public const STATUS = 409;

    public const DESCRIPTION = 'That company is already invited or a partner on this project';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.partner_already_on');
    }
}
