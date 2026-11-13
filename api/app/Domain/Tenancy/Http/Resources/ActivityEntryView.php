<?php

namespace App\Domain\Tenancy\Http\Resources;

use App\Domain\Platform\Services\ActivityEntry;

/** An activity entry with the names it shows. */
final readonly class ActivityEntryView
{
    public function __construct(public ActivityEntry $entry, public ?string $actorName, public ?string $subjectLabel) {}
}
