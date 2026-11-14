<?php

namespace App\Domain\Sicala\Exceptions;

use App\Support\Api\ApiError;

/** Sícala is still answering in this conversation */
final class SicalaBusy extends ApiError
{
    public const CODE = 'sicala_busy';

    public const STATUS = 409;

    public const DESCRIPTION = 'Sícala is still answering in this conversation';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.sicala_busy');
    }
}
