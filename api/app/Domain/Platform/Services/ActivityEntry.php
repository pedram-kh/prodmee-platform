<?php

namespace App\Domain\Platform\Services;

use Illuminate\Support\Carbon;

/** One activity row as other domains read it (ids and codes; names are resolved by the reader). */
final readonly class ActivityEntry
{
    /** @param  array<string, mixed>  $properties */
    public function __construct(
        public string $id,
        public string $event,
        public ?string $actorId,
        public ?string $subjectType,
        public ?string $subjectId,
        public array $properties,
        public Carbon $createdAt,
    ) {}
}
