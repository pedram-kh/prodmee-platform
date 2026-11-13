<?php

namespace App\Domain\Identity\Services;

use App\Domain\Platform\Services\ImageUrls;

/** The small card shown on the Team list (P1-04, D8, P14 = A). */
final readonly class ProfileCard
{
    /**
     * @param  list<array{country: string, city: string|null}>  $locations
     * @param  list<string>  $languages
     */
    public function __construct(
        public string $userId,
        public string $displayName,
        public ?string $headline,
        public ?string $primaryRole,
        public array $locations,
        public array $languages,
        public int $creditCount,
        public ?string $availability,
        public ?ImageUrls $photo,
    ) {}
}
