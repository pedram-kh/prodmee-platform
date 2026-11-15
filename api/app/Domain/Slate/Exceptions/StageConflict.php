<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/** The project is no longer at the stage the move started from (P2-01). */
final class StageConflict extends ApiError
{
    public const CODE = 'stage_conflict';

    public const STATUS = 409;

    public const DESCRIPTION = 'The project is no longer at the stage the move started from';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.stage_conflict');
    }
}
