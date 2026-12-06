<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The signed-in person has no writer persona (P4). */
final class NotAWriter extends ApiError
{
    public const CODE = 'not_a_writer';

    public const STATUS = 403;

    public const DESCRIPTION = 'The signed-in person has no writer persona';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.not_a_writer');
    }
}
