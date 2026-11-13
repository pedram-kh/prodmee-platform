<?php

namespace App\Domain\Platform\Services\Exceptions;

use App\Support\Api\ApiError;

/** No such upload of yours */
final class UploadNotFound extends ApiError
{
    public const CODE = 'upload_not_found';

    public const STATUS = 404;

    public const DESCRIPTION = 'No such upload of yours';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.upload_not_found');
    }
}
