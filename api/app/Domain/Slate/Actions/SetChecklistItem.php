<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Tick or untick a checklist item (P2-01, D7). The request says the value it wants, never "flip"
 * (the old platform's flip raced: two clicks undid each other). The item's row is locked while it
 * is read and changed; a first tick that races another first tick meets the unique key and is
 * retried once, so both end on the same value. Ticking records who and when; unticking clears
 * them; project.checklist_changed records the item and the value, only when it changed.
 */
final class SetChecklistItem
{
    public function __construct(private readonly Activity $activity) {}

    public function __invoke(Project $project, string $itemKey, bool $done, string $actorId): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        try {
            $this->set($project, $itemKey, $done, $actorId);
        } catch (QueryException $e) {
            if ($e->getCode() !== '23505') {
                throw $e;
            }
            $this->set($project, $itemKey, $done, $actorId);
        }
    }

    private function set(Project $project, string $itemKey, bool $done, string $actorId): void
    {
        DB::transaction(function () use ($project, $itemKey, $done, $actorId): void {
            $item = ProjectChecklistItem::query()->where('project_id', $project->id)->where('item_key', $itemKey)->lockForUpdate()->first()
                ?? new ProjectChecklistItem(['project_id' => $project->id, 'item_key' => $itemKey, 'done' => false]);
            if ($item->exists && $item->done === $done) {
                return;
            }
            if (! $item->exists && ! $done) {
                return;
            }
            $item->done = $done;
            $item->done_by = $done ? $actorId : null;
            $item->done_at = $done ? now() : null;
            $item->save();
            $this->activity->company(ActivityEvent::ProjectChecklistChanged, $actorId, 'project', $project->id, ['item' => $itemKey, 'done' => $done]);
        });
    }
}
