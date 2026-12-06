<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** Your company already has an offer on this story (P4 run 2). */
final class OfferExists extends ApiError
{
    public const CODE = 'offer_exists';

    public const STATUS = 409;

    public const DESCRIPTION = 'Your company already has an offer on this story';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.offer_exists');
    }
}
