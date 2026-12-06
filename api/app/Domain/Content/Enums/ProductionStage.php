<?php

namespace App\Domain\Content\Enums;

/** How far a story is made (P4; the prototype's PROD_STAGES, N4691–4697), with the meter's percent. */
enum ProductionStage: string
{
    case Concept = 'concept';
    case Script = 'script';
    case Packaged = 'packaged';
    case Proof = 'proof';
    case Pilot = 'pilot';
    case Partial = 'partial';
    case Completed = 'completed';

    public function percent(): int
    {
        return match ($this) {
            self::Concept => 12,
            self::Script => 26,
            self::Packaged => 44,
            self::Proof => 58,
            self::Pilot => 72,
            self::Partial => 85,
            self::Completed => 100,
        };
    }
}
