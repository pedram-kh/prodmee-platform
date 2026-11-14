<?php

namespace App\Domain\Sicala\Enums;

enum ToolRunStatus: string
{
    case Proposed = 'proposed';
    case Confirmed = 'confirmed';
    case Executed = 'executed';
    case Rejected = 'rejected';
    case Failed = 'failed';
}
