<?php

namespace App\Domain\Content\Enums;

/** A company's request for a story's gated materials (P4 run 2, P4 = A). */
enum AccessStatus: string
{
    case Pending = 'pending';
    case Granted = 'granted';
    case Declined = 'declined';
    case Revoked = 'revoked';
}
