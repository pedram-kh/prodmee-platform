<?php

namespace App\Domain\Slate\Services;

/**
 * A showcase as a client sees it (P2-04, X6b), read inside setter S8: its title and note, its live
 * projects in order (as cards; their documents are on each project's page) and the company.
 */
final readonly class PublicShowcase
{
    /**
     * @param  list<PublicProject>  $projects
     * @param  array{name: string, logo: array{sm: string, lg: string}|null}  $company
     */
    public function __construct(
        public string $title,
        public ?string $note,
        public array $projects,
        public array $company,
    ) {}
}
