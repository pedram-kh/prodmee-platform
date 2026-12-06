<?php

namespace App\Domain\Content\Services;

use App\Support\Api\ApiError;

/** P4: the account already has the writer persona. In Services: Identity's sign-up may catch it. */
final class WriterExists extends ApiError
{
    public const CODE = 'writer_exists';

    public const STATUS = 409;

    public const DESCRIPTION = 'The account already has the writer persona';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.writer_exists');
    }
}
