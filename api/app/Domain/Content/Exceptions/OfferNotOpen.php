<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The offer is no longer open to this answer (P4 run 2). */
final class OfferNotOpen extends ApiError
{
    public const CODE = 'offer_not_open';

    public const STATUS = 409;

    public const DESCRIPTION = 'The offer is no longer open to this answer';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.offer_not_open');
    }
}
