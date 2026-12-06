<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The request is no longer open to this answer (P4 run 2). */
final class RequestNotOpen extends ApiError
{
    public const CODE = 'request_not_open';

    public const STATUS = 409;

    public const DESCRIPTION = 'The request is no longer open to this answer';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.request_not_open');
    }
}
