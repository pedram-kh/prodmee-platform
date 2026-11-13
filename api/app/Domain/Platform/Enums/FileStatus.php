<?php

namespace App\Domain\Platform\Enums;

/** The life of an uploaded file (P1-04): asked for, confirmed and being processed, usable, refused. */
enum FileStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Rejected = 'rejected';
}
