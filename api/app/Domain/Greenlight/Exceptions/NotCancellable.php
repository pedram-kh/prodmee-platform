<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** CH-011 X8: only a pipeline still at Submission with nothing entered can be cancelled. */
final class NotCancellable extends ApiError
{
    public const CODE = 'greenlight_not_cancellable';

    public const STATUS = 409;

    public const DESCRIPTION = 'The pipeline has moved on or has something entered: it can no longer be cancelled';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_not_cancellable');
    }
}
