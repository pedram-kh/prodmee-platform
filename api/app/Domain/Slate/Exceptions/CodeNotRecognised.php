<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/** No company has this partner code (P2-02 half 2, D7 amendment a); nothing was created. */
final class CodeNotRecognised extends ApiError
{
    public const CODE = 'code_not_recognised';

    public const STATUS = 422;

    public const DESCRIPTION = 'No company has this code';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.code_not_recognised');
    }
}
