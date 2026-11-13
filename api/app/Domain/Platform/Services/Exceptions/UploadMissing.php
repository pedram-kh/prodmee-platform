<?php

namespace App\Domain\Platform\Services\Exceptions;

use App\Support\Api\ApiError;

/** The file did not reach storage */
final class UploadMissing extends ApiError
{
    public const CODE = 'upload_missing';

    public const STATUS = 422;

    public const DESCRIPTION = 'The file did not reach storage';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.upload_missing');
    }
}
