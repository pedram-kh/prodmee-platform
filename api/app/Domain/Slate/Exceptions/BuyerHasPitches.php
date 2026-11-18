<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/** A buyer with live pitches cannot be deleted; move or delete them first (P2-04, QA11). */
final class BuyerHasPitches extends ApiError
{
    public const CODE = 'buyer_has_pitches';

    public const STATUS = 409;

    public const DESCRIPTION = 'The buyer has pitches; move or delete them first';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.buyer_has_pitches');
    }
}
