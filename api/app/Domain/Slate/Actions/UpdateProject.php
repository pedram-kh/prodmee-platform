<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Change a project's fields (P2-01, D6), never its stage (MoveProjectStage) or company. Records
 * project.updated with the names of the fields that changed; nothing when nothing changed.
 */
final class UpdateProject
{
    /** Column => the name in the activity row and the API. */
    private const NAMES = [
        'title' => 'title', 'format' => 'format', 'format_option_id' => 'format', 'genre' => 'genre',
        'genre_option_id' => 'genre', 'origin' => 'origin', 'budget_tier' => 'budget_tier',
        'language' => 'language', 'episodes' => 'episodes', 'territory' => 'territory',
        'logline' => 'logline', 'tagline' => 'tagline', 'concept' => 'concept', 'why_now' => 'why_now',
        'references_text' => 'references', 'participants' => 'participants', 'packaging' => 'packaging',
        'notes' => 'notes', 'production_type' => 'production_type',
    ];

    public function __construct(private readonly Activity $activity) {}

    /** @param  array<string, string|null>  $changes  columns of Project::EDITABLE */
    public function __invoke(Project $project, array $changes, string $actorId): Project
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }

        DB::transaction(function () use ($project, $changes, $actorId): void {
            $project->fill(array_intersect_key($changes, array_flip(Project::EDITABLE)));
            $changed = array_values(array_unique(array_map(fn (string $column) => self::NAMES[$column], array_keys($project->getDirty()))));
            if ($changed === []) {
                return;
            }
            $project->save();
            $this->activity->company(ActivityEvent::ProjectUpdated, $actorId, 'project', $project->id, ['fields' => $changed]);
        });

        return $project;
    }
}
