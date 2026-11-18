<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Pitch;

/** A pitch for its resource, with its project's title and its buyer's platform (P2-04). */
final readonly class PitchView
{
    public function __construct(public Pitch $pitch, public string $projectTitle, public string $buyerPlatform) {}
}
