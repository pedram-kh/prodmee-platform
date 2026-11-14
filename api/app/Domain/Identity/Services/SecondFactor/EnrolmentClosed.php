<?php

namespace App\Domain\Identity\Services\SecondFactor;

use App\Support\Api\ApiError;

/** Enrolment is closed: an operator must open it (P1-07, D5). */
final class EnrolmentClosed extends ApiError
{
    public const CODE = 'enrolment_closed';

    public const STATUS = 409;

    public const DESCRIPTION = 'Enrolment is closed: an operator must open it';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.enrolment_closed');
    }
}
