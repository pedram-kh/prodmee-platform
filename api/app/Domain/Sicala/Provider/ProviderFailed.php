<?php

namespace App\Domain\Sicala\Provider;

use RuntimeException;

/**
 * A provider failure as a code (P1-06, I6 T7): `unavailable`, `rate_limited`, `key_invalid`,
 * `refused`, `bad_request`. The upstream message is never kept: it may echo request content.
 */
final class ProviderFailed extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('sicala.provider.'.$reason);
    }
}
