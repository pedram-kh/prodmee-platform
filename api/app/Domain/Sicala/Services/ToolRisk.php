<?php

namespace App\Domain\Sicala\Services;

/**
 * read: runs when the model calls it. write: anything that writes, sends email or is outward-facing;
 * only ever proposed, and run when the person confirms (P1-06, D4).
 */
enum ToolRisk: string
{
    case Read = 'read';
    case Write = 'write';
}
