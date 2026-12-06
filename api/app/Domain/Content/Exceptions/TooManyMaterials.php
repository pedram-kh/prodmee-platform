<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** A story has at most 20 materials (P4). */
final class TooManyMaterials extends ApiError
{
    public const CODE = 'too_many_materials';

    public const STATUS = 422;

    public const DESCRIPTION = 'A story has at most 20 materials';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.too_many_materials');
    }
}
