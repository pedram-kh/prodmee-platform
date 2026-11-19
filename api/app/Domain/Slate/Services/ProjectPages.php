<?php

namespace App\Domain\Slate\Services;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Slate\Actions\ProjectCover;
use App\Domain\Slate\Http\Resources\ProjectDetail;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/** What a project's page needs, in a few queries (P2-01, D6, D7); an external's page has no comments (P2-02 D5). */
final class ProjectPages
{
    public function __construct(
        private readonly Accounts $accounts,
        private readonly ProjectAccess $access,
        private readonly PartnerAccess $partners,
        private readonly Companies $companies,
        private readonly ProjectCover $covers,
    ) {}

    public function detail(Project $project, Authenticatable $user): ProjectDetail
    {
        // P2-02 half 2: a shared project's children are the owner's (tenancy.md X5b).
        $this->partners->loadOptions($project);
        $checklist = array_values($this->partners->rows($project, ProjectChecklistItem::class)->orderBy('item_key')->get()->all());
        $links = array_values($this->partners->rows($project, ProjectLink::class)->whereNull('collection')->orderBy('position')->orderBy('id')->get()->all());
        $audience = $this->access->audience($project);
        $comments = ProjectAccess::seesComments($audience) ? $this->partners->rows($project, ProjectComment::class)->count() : 0;
        $ids = array_values(array_filter([$project->created_by, ...array_map(fn (ProjectChecklistItem $i) => $i->done_by, $checklist)], 'is_string'));
        $gate = Gate::forUser($user);
        $grant = $project->partnerGrant;
        $live = ! $project->trashed();

        return new ProjectDetail($project, $checklist, $links, $comments, $this->accounts->summaries(array_values(array_unique($ids))), $audience, [
            'update' => $live && $gate->allows('update', $project),
            'comment' => $gate->allows('comment', $project),
            'managePeople' => $live && $gate->allows('managePeople', $project),
            'managePartners' => $gate->allows('managePartners', $project),
            'managePartnerPeople' => $grant !== null && $gate->allows('coproduce', Project::class),
            'leave' => $grant !== null && $gate->allows('coproduce', Project::class),
            'archive' => $live && $gate->allows('archive', $project),
            'restore' => $project->trashed() && $gate->allows('restore', $project),
            'manageDocuments' => $live && $gate->allows('manageDocuments', $project),
            'removeCover' => $live && $project->cover_file_id !== null && $gate->allows('removeCover', $project),
            'autofill' => $live && $gate->allows('autofill', $project),
            'share' => $live && $gate->allows('share', $project),
            // P2-05: the depth sections (D-B1).
            'seeBudget' => ProjectAccess::seesMoney($audience),
            'editBudget' => $live && $gate->allows('editBudget', $project),
            'seeShortlist' => ProjectAccess::seesShortlist($audience),
            'editShortlist' => $live && $gate->allows('editShortlist', $project),
            'editPrepro' => $live && $gate->allows('editPrepro', $project),
            'seeMedia' => ProjectAccess::seesVideo($audience),
            'manageDistribution' => $gate->allows('manageDistribution', $project),
        ],
            $grant === null ? null : ['id' => $project->company_id, 'name' => $this->companies->names([$project->company_id])[$project->company_id] ?? ''],
            $grant === null ? null : ['id' => $grant->grantId, 'access' => $grant->access],
            $grant !== null || $this->partners->coproduced([$project->id]) !== [],
            $this->covers->urls($project),
        );
    }
}
