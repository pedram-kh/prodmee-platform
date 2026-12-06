<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use Illuminate\Support\Facades\DB;

/**
 * Create a project (P2-01, D6): stage `idea`, the creator recorded, project.created in the same
 * transaction. P2-02 D3: the creator is put on the project in the same transaction, so a member never
 * loses the project they just made. The policy and the request have decided; format and genre are resolved (C7).
 */
final class CreateProject
{
    public function __construct(private readonly Activity $activity) {}

    /** @param  array<string, string|null>  $fields  columns of Project::EDITABLE */
    public function __invoke(array $fields, string $actorId): Project
    {
        return DB::transaction(function () use ($fields, $actorId): Project {
            $project = new Project(array_intersect_key($fields, array_flip(Project::EDITABLE)));
            $project->stage = 'idea';
            $project->stage_changed_at = now();
            $project->created_by = $actorId;
            $project->save();
            ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $actorId, 'added_by' => $actorId]);
            $this->activity->company(ActivityEvent::ProjectCreated, $actorId, 'project', $project->id);

            return $project;
        });
    }

    /**
     * P4 run 2 (P8 = A, Clearance Q1): the project a writer's accepted deal becomes, in the offer's
     * company, created inside setter S10. The story's fields are copied as data; stage `development`
     * (the prototype), `origin = content`, production type `proprietary`, `story_id`; no budget tier.
     * One person on it (`$memberId`, chosen by the caller). `created_by` is that person; the activity's
     * actor is the writer, who accepted.
     *
     * @param  array<string, string|null>  $fields  columns of Project::EDITABLE (the story's)
     */
    public function fromDeal(array $fields, string $storyId, string $memberId, string $writerUserId): Project
    {
        $project = new Project(array_intersect_key($fields, array_flip(Project::EDITABLE)));
        $project->forceFill(['origin' => 'content', 'production_type' => 'proprietary', 'story_id' => $storyId, 'budget_tier' => null]);
        $project->stage = 'development';
        $project->stage_changed_at = now();
        $project->created_by = $memberId;
        $project->save();
        ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $memberId, 'added_by' => null]);
        $this->activity->company(ActivityEvent::ProjectCreated, $writerUserId, 'project', $project->id);

        return $project;
    }
}
