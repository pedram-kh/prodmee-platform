<?php

namespace App\Domain\Sicala\Exceptions;

use App\Support\Api\ApiError;

/** No AI key is set for the platform or this company */
final class NotConfigured extends ApiError
{
    public const CODE = 'sicala_not_configured';

    public const STATUS = 503;

    public const DESCRIPTION = 'No AI key is set for the platform or this company';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.sicala_not_configured');
    }
}
