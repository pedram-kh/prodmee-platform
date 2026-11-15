<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Exceptions\StageConflict;
use App\Domain\Slate\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Move a project to another stage (P2-01, D4, P4 = A): the only code that writes `stage` after
 * creation (SlateArchTest). The move names the stage the person saw (`from`). The database changes
 * the row only if it is still there, in one statement:
 *
 *   update projects set stage = :to, stage_changed_at = :now, updated_at = :now
 *    where id = :id and company_id = :company and stage = :from and deleted_at is null
 *
 * A second move waiting on the row lock re-checks that condition against the committed row
 * (Postgres, read committed), so of two moves from the same stage exactly one matches: no read in
 * PHP decides it (the P1-01 trap). The activity row is written in the same transaction, so an
 * accepted move always has one and a refused move has none. The clock is the application's
 * (P1-07 trap: one clock), bound into the statement.
 *
 * When nothing matched: an archived project → 409 project_archived; already at `to` (two people
 * made the same move) → unchanged, no row; otherwise → 409 stage_conflict.
 */
final class MoveProjectStage
{
    public function __construct(private readonly Activity $activity) {}

    public function __invoke(Project $project, string $from, string $to, string $actorId): Project
    {
        $moved = DB::transaction(function () use ($project, $from, $to, $actorId): bool {
            $now = now();
            $count = Project::query()
                ->whereKey($project->id)
                ->where('stage', $from)
                ->update(['stage' => $to, 'stage_changed_at' => $now, 'updated_at' => $now]);
            if ($count !== 1) {
                return false;
            }
            $this->activity->company(ActivityEvent::ProjectStageChanged, $actorId, 'project', $project->id, ['from' => $from, 'to' => $to]);

            return true;
        });

        $current = Project::query()->withTrashed()->whereKey($project->id)->firstOrFail();
        if (! $moved) {
            if ($current->trashed()) {
                throw new ProjectArchived;
            }
            if ($current->stage !== $to) {
                throw new StageConflict;
            }
        }

        return $current;
    }
}
