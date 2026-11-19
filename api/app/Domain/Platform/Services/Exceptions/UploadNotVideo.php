<?php

namespace App\Domain\Platform\Services\Exceptions;

use App\Support\Api\ApiError;

/** The uploaded file is not an MP4 or MOV video (its first bytes have no allowed `ftyp` brand) */
final class UploadNotVideo extends ApiError
{
    public const CODE = 'upload_not_video';

    public const STATUS = 422;

    public const DESCRIPTION = 'The uploaded file is not an MP4 or MOV video';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.upload_not_video');
    }
}
