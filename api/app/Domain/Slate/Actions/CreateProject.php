<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Create a project (P2-01, D6): stage `idea`, the creator recorded, project.created in the same
 * transaction. The policy and the request have decided; format and genre are resolved (C7).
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
            $this->activity->company(ActivityEvent::ProjectCreated, $actorId, 'project', $project->id);

            return $project;
        });
    }
}
