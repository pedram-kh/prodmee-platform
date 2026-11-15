<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Archive a project (soft delete; owners and admins, P5 = A) or restore it to the stage it had.
 * Archiving an archived project, or restoring a live one, changes and records nothing.
 */
final class ArchiveProject
{
    public function __construct(private readonly Activity $activity) {}

    public function archive(Project $project, string $actorId): Project
    {
        if (! $project->trashed()) {
            DB::transaction(function () use ($project, $actorId): void {
                $project->delete();
                $this->activity->company(ActivityEvent::ProjectArchived, $actorId, 'project', $project->id);
            });
        }

        return $project;
    }

    public function restore(Project $project, string $actorId): Project
    {
        if ($project->trashed()) {
            DB::transaction(function () use ($project, $actorId): void {
                $project->restore();
                $this->activity->company(ActivityEvent::ProjectRestored, $actorId, 'project', $project->id);
            });
        }

        return $project;
    }
}
