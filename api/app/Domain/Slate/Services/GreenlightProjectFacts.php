<?php

namespace App\Domain\Slate\Services;

/**
 * The project fields a greenlight pipeline shows (P3, C1's allowlist): its title, format and genre (as
 * the project resource shapes them), and what the intake form is pre-filled from (the genre's name or
 * code, the logline, the tagline). Nothing else of the project.
 */
final readonly class GreenlightProjectFacts
{
    /**
     * @param  array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null  $format
     * @param  array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null  $genre
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?array $format,
        public ?array $genre,
        public ?string $genreText,
        public ?string $logline,
        public ?string $tagline,
        public bool $archived,
    ) {}
}
