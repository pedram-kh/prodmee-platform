<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** More than half of the committee must vote before the vote is closed (P3). */
final class QuorumMissing extends ApiError
{
    public const CODE = 'greenlight_quorum_missing';

    public const STATUS = 409;

    public const DESCRIPTION = 'More than half of the committee must vote before the vote is closed';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_quorum_missing');
    }
}
