<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/** The company already has a buyer with this platform name, ignoring case (P2-04, DA-T12). */
final class BuyerExists extends ApiError
{
    public const CODE = 'buyer_exists';

    public const STATUS = 409;

    public const DESCRIPTION = 'A buyer with this platform name already exists';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.buyer_exists');
    }
}
