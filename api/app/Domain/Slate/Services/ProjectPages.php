<?php

namespace App\Domain\Slate\Services;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Slate\Http\Resources\ProjectDetail;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectLink;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/** What a project's page needs, in a few queries (P2-01, D6, D7). */
final class ProjectPages
{
    public function __construct(private readonly Accounts $accounts) {}

    public function detail(Project $project, Authenticatable $user): ProjectDetail
    {
        $project->loadMissing(['formatOption', 'genreOption']);
        $checklist = array_values(ProjectChecklistItem::query()->where('project_id', $project->id)->orderBy('item_key')->get()->all());
        $links = array_values(ProjectLink::query()->where('project_id', $project->id)->orderBy('position')->orderBy('id')->get()->all());
        $comments = ProjectComment::query()->where('project_id', $project->id)->count();
        $ids = array_values(array_filter([$project->created_by, ...array_map(fn (ProjectChecklistItem $i) => $i->done_by, $checklist)], 'is_string'));
        $gate = Gate::forUser($user);

        return new ProjectDetail($project, $checklist, $links, $comments, $this->accounts->summaries(array_values(array_unique($ids))), [
            'update' => ! $project->trashed() && $gate->allows('update', $project),
            'archive' => ! $project->trashed() && $gate->allows('archive', $project),
            'restore' => $project->trashed() && $gate->allows('restore', $project),
        ]);
    }
}
