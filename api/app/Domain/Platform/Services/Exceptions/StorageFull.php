<?php

namespace App\Domain\Platform\Services\Exceptions;

use App\Support\Api\ApiError;

/** The company's storage is full: the upload would pass its quota */
final class StorageFull extends ApiError
{
    public const CODE = 'storage_full';

    public const STATUS = 422;

    public const DESCRIPTION = "The company's storage is full: the upload would pass its quota";

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.storage_full');
    }
}
