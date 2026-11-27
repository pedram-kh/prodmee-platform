<?php

namespace App\Domain\Greenlight\Http\Resources;

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Slate\Services\GreenlightProjectFacts;

/** A row of the Greenlight page (P9 = A). */
final readonly class GreenlightRowView
{
    public function __construct(public Greenlight $greenlight, public GreenlightProjectFacts $project, public bool $insider, public bool $waiting) {}
}
