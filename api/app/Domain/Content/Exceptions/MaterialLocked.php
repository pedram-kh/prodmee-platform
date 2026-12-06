<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The material is gated and your company has no access (P4). */
final class MaterialLocked extends ApiError
{
    public const CODE = 'material_locked';

    public const STATUS = 403;

    public const DESCRIPTION = 'The material is gated and your company has no access';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.material_locked');
    }
}
