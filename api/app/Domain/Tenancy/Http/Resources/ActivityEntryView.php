<?php

namespace App\Domain\Tenancy\Http\Resources;

use App\Domain\Platform\Services\ActivityEntry;

/** An activity entry with the names it shows (`personName`: the person a project row is about, P2-02 walk F3). */
final readonly class ActivityEntryView
{
    public function __construct(public ActivityEntry $entry, public ?string $actorName, public ?string $subjectLabel, public ?string $personId = null, public ?string $personName = null) {}
}
