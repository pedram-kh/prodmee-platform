<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** All 22 check-list items must be answered (P3). */
final class ChecklistIncomplete extends ApiError
{
    public const CODE = 'greenlight_checklist_incomplete';

    public const STATUS = 409;

    public const DESCRIPTION = 'All 22 check-list items must be answered';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_checklist_incomplete');
    }
}
