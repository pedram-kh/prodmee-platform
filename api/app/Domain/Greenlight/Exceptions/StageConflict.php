<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** The pipeline is no longer where this action started from (P3). */
final class StageConflict extends ApiError
{
    public const CODE = 'greenlight_stage_conflict';

    public const STATUS = 409;

    public const DESCRIPTION = 'The pipeline is no longer where this action started from';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_stage_conflict');
    }
}
