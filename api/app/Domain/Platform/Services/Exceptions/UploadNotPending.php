<?php

namespace App\Domain\Platform\Services\Exceptions;

use App\Support\Api\ApiError;

/** The upload was already confirmed or refused */
final class UploadNotPending extends ApiError
{
    public const CODE = 'upload_not_pending';

    public const STATUS = 409;

    public const DESCRIPTION = 'The upload was already confirmed or refused';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.upload_not_pending');
    }
}
