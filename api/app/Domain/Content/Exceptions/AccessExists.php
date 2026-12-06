<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** Your company already asked for or has access to this story (P4 run 2). */
final class AccessExists extends ApiError
{
    public const CODE = 'access_exists';

    public const STATUS = 409;

    public const DESCRIPTION = 'Your company already asked for or has access to this story';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.access_exists');
    }
}
