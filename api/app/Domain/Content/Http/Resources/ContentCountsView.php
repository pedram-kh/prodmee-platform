<?php

namespace App\Domain\Content\Http\Resources;

/** The badges (P4 run 2): offers waiting for the viewer's answer; for a writer, pending requests too. */
final readonly class ContentCountsView
{
    public function __construct(public int $offers, public int $requests) {}
}
