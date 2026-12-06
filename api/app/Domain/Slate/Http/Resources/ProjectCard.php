<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Platform\Services\ImageUrls;
use App\Domain\Slate\Models\Project;

/**
 * A project as a card (P2-01, D5, D6) with its first four people and how many there are (P2-02, P8);
 * how the person sees it, and for co-productions (half 2, D10, D12) the owner company of a shared
 * project and the "Coprod" mark.
 */
final readonly class ProjectCard
{
    /**
     * @param  list<ProjectPerson>  $people
     * @param  'internal'|'external'|'partner_read'|'partner_edit'  $audience
     * @param  array{id: string, name: string}|null  $sharedBy
     * @param  array{status: string, stage: string}|null  $greenlight
     * @param  list<array{id: string, name: string}>  $partners
     */
    public function __construct(
        public Project $project,
        public array $people,
        public int $peopleCount,
        public string $audience = 'internal',
        public ?array $sharedBy = null,
        public bool $coprod = false,
        public ?ImageUrls $cover = null,
        /** P3 walk F7: the project's greenlight status and stage, for internal people only (else null). */
        public ?array $greenlight = null,
        /** CH-011 X9: the active partner companies of the company's own project (internal people only). */
        public array $partners = [],
    ) {}
}
