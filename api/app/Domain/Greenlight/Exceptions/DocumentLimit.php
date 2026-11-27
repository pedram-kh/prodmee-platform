<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** A quadrant holds at most 20 documents (P3). */
final class DocumentLimit extends ApiError
{
    public const CODE = 'greenlight_document_limit';

    public const STATUS = 409;

    public const DESCRIPTION = 'A quadrant holds at most 20 documents';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_document_limit');
    }
}
