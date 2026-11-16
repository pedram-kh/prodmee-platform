<?php

namespace App\Domain\Platform\Services\Exceptions;

use App\Support\Api\ApiError;

/** The file is not the declared type (an image, or a P2-03 document type) */
final class UploadWrongType extends ApiError
{
    public const CODE = 'upload_wrong_type';

    public const STATUS = 422;

    public const DESCRIPTION = 'The file is not the declared type';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.upload_wrong_type');
    }
}
