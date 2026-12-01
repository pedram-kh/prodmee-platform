<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/** The company has calendar subscribe links turned off (CH-010 P8); no link can be made. */
final class CalendarFeedsOff extends ApiError
{
    public const CODE = 'calendar_feeds_off';

    public const STATUS = 409;

    public const DESCRIPTION = 'Calendar subscribe links are turned off for this company';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.calendar_feeds_off');
    }
}
