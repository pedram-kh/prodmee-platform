<?php

namespace App\Domain\Identity\Exceptions;

use App\Support\Api\ApiError;

/**
 * The one answer for every failed sign-in: wrong, expired, used or locked code, unknown email or
 * disabled account (P1-01, T7). The real reason goes to the log only.
 */
final class InvalidLoginCode extends ApiError
{
    public const CODE = 'invalid_code';

    public const STATUS = 422;

    public const DESCRIPTION = 'The code is not valid (same answer for every reason)';

    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::CODE, self::STATUS, 'auth.invalid_code');
    }
}
