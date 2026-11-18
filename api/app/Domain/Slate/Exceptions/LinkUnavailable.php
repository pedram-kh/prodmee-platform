<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/**
 * A public share or showcase page that cannot be shown (P2-04, D-A4): unknown, malformed, revoked,
 * regenerated, expired, the project archived, the showcase deleted or the company suspended all give
 * this same answer, so a client cannot tell which.
 */
final class LinkUnavailable extends ApiError
{
    public const CODE = 'link_unavailable';

    public const STATUS = 404;

    public const DESCRIPTION = 'This link is no longer available';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.link_unavailable');
    }
}
