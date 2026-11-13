<?php

namespace App\Domain\Platform\Services\Exceptions;

use App\Support\Api\ApiError;

/** The stored file is larger than allowed */
final class UploadTooLarge extends ApiError
{
    public const CODE = 'upload_too_large';

    public const STATUS = 422;

    public const DESCRIPTION = 'The stored file is larger than allowed';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.upload_too_large');
    }
}
