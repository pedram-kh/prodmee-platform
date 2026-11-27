<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** That stage has already been decided (P3). */
final class StageDecided extends ApiError
{
    public const CODE = 'greenlight_stage_decided';

    public const STATUS = 409;

    public const DESCRIPTION = 'That stage has already been decided';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_stage_decided');
    }
}
