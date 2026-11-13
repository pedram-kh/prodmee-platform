<?php

namespace App\Domain\Platform\Images;

use App\Domain\Platform\Enums\RejectionReason;
use RuntimeException;

/** The worker refused an image (P1-04 upload flow, step 4). */
final class ImageRejected extends RuntimeException
{
    public function __construct(public readonly RejectionReason $reason)
    {
        parent::__construct($reason->value);
    }
}
