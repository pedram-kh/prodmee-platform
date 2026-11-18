<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Showcase;

/** A showcase for its owner-side resource (P2-04): its projects in order, by id and title. */
final readonly class ShowcaseView
{
    /** @param  list<array{id: string, title: string}>  $projects */
    public function __construct(public Showcase $showcase, public array $projects) {}
}
