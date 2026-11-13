<?php

namespace App\Domain\Identity\Services;

use App\Domain\Platform\Services\ImageUrls;

/**
 * A whole profile as shown and edited (P1-04, D2). `saved` is false while the person has never
 * saved one: the document is then built from their account name, and no row exists (P8 = A).
 */
final readonly class ProfileDocument
{
    public const LINK_KEYS = ['imdb', 'linkedin', 'instagram', 'facebook', 'vimeo', 'website'];

    /**
     * @param  list<string>  $languages
     * @param  list<string>  $skills
     * @param  array<string, string|null>  $links  every LINK_KEYS key
     * @param  list<string>  $roles
     * @param  list<array{country: string, city: string|null}>  $locations
     * @param  list<array{title: string, role: string, year: int|null, source: string, verified: bool}>  $credits
     */
    public function __construct(
        public string $userId,
        public bool $saved,
        public string $displayName,
        public ?string $headline,
        public ?string $bio,
        public ?string $availability,
        public string $visibility,
        public array $languages,
        public array $skills,
        public array $links,
        public array $roles,
        public array $locations,
        public array $credits,
        public ?ImageUrls $photo,
    ) {}
}
