<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** This vote is no longer open (P3). */
final class VoteClosed extends ApiError
{
    public const CODE = 'greenlight_vote_closed';

    public const STATUS = 409;

    public const DESCRIPTION = 'This vote is no longer open';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_vote_closed');
    }
}
