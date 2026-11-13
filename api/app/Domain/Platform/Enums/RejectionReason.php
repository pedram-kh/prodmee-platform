<?php

namespace App\Domain\Platform\Enums;

/** Why an upload was refused after it reached storage (P1-04 upload flow, steps 3 and 4). */
enum RejectionReason: string
{
    case Missing = 'missing';
    case TooLarge = 'too_large';
    case WrongType = 'wrong_type';
    case Undecodable = 'undecodable';
    case TooManyPixels = 'too_many_pixels';
}
