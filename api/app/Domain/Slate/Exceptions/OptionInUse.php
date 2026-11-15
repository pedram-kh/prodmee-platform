<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/** The option is used by a project; hide it instead (P2-01). */
final class OptionInUse extends ApiError
{
    public const CODE = 'option_in_use';

    public const STATUS = 409;

    public const DESCRIPTION = 'The option is used by a project; hide it instead';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.option_in_use');
    }
}
