<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectLink;

/**
 * A project with what its page shows (P2-01, D6, D7): the ticked checklist items with who and
 * when, the links, the number of comments, the people named (read through Identity's services),
 * and what the person may do.
 */
final readonly class ProjectDetail
{
    /**
     * @param  list<ProjectChecklistItem>  $checklist
     * @param  list<ProjectLink>  $links
     * @param  array<string, AccountRef>  $people
     * @param  array{update: bool, archive: bool, restore: bool}  $can
     */
    public function __construct(
        public Project $project,
        public array $checklist,
        public array $links,
        public int $commentCount,
        public array $people,
        public array $can,
    ) {}
}
