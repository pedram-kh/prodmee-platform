<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Platform\Services\ImageUrls;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectLink;

/**
 * A project with what its page shows (P2-01, D6, D7): the ticked checklist items with who and
 * when, the links, the number of comments, the people named (read through Identity's services),
 * how the person sees it (`internal` or `external`, P2-02 D5) and what they may do.
 */
final readonly class ProjectDetail
{
    /**
     * @param  list<ProjectChecklistItem>  $checklist
     * @param  list<ProjectLink>  $links
     * @param  array<string, AccountRef>  $people
     * @param  'internal'|'external'|'partner_read'|'partner_edit'  $audience
     * @param  array{update: bool, comment: bool, managePeople: bool, managePartners: bool, managePartnerPeople: bool, leave: bool, archive: bool, restore: bool, manageDocuments: bool, removeCover: bool, autofill: bool, share: bool, seeBudget: bool, editBudget: bool, seeShortlist: bool, editShortlist: bool, editPrepro: bool, seeMedia: bool, manageDistribution: bool}  $can
     * @param  array{id: string, name: string}|null  $sharedBy
     * @param  array{id: string, access: string}|null  $partnership
     */
    public function __construct(
        public Project $project,
        public array $checklist,
        public array $links,
        public int $commentCount,
        public array $people,
        public string $audience,
        public array $can,
        public ?array $sharedBy = null,
        public ?array $partnership = null,
        public bool $coprod = false,
        public ?ImageUrls $cover = null,
    ) {}
}
