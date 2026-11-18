<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Slate\Models\ShowcaseProject;
use App\Domain\Slate\Services\ShareTokens;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Showcases (P2-04, DA-T14, C1, C2): a title, an optional note, the projects in order, documents
 * off unless asked, an optional expiry. A new link replaces the token on the row (the old one stops
 * at once). Deleting is soft (deleted_at, deleted_by) and the token stops at once. Removing a
 * project removes that one association row only. The token is never in activity.
 */
final class ManageShowcases
{
    public function __construct(private readonly Activity $activity) {}

    /**
     * @param  list<Project>  $projects
     */
    public function create(string $title, ?string $note, array $projects, bool $shareDocuments, ?Carbon $expiresAt, string $actorId): Showcase
    {
        self::live($projects);

        return DB::transaction(function () use ($title, $note, $projects, $shareDocuments, $expiresAt, $actorId): Showcase {
            $t = ShareTokens::make(ShareTokens::SHOWCASE);
            $showcase = new Showcase;
            $showcase->forceFill([
                'token_hash' => $t['hash'], 'token_encrypted' => $t['encrypted'], 'title' => $title, 'note' => $note,
                'share_documents' => $shareDocuments, 'expires_at' => $expiresAt, 'view_count' => 0, 'created_by' => $actorId,
            ])->save();
            foreach ($projects as $i => $project) {
                ShowcaseProject::query()->create(['showcase_id' => $showcase->id, 'project_id' => $project->id, 'position' => $i + 1]);
            }
            $this->activity->company(ActivityEvent::ShowcaseCreated, $actorId, 'showcase', $showcase->id);

            return $showcase;
        });
    }

    /**
     * @param  array{title?: string, note?: string|null, share_documents?: bool, expires_at?: Carbon|null}  $fields
     * @param  list<Project>|null  $projects  null: unchanged
     */
    public function update(Showcase $showcase, array $fields, ?array $projects, string $actorId): Showcase
    {
        if ($projects !== null) {
            self::live($projects);
        }

        return DB::transaction(function () use ($showcase, $fields, $projects, $actorId): Showcase {
            $showcase->forceFill($fields);
            $changed = array_values(array_intersect(['title', 'note', 'share_documents', 'expires_at'], array_keys($showcase->getDirty())));
            $showcase->save();
            if ($projects !== null && $this->syncProjects($showcase, $projects)) {
                $changed[] = 'projects';
            }
            if ($changed !== []) {
                $this->activity->company(ActivityEvent::ShowcaseUpdated, $actorId, 'showcase', $showcase->id, ['fields' => $changed]);
            }

            return $showcase;
        });
    }

    public function regenerate(Showcase $showcase, string $actorId): Showcase
    {
        return DB::transaction(function () use ($showcase, $actorId): Showcase {
            $t = ShareTokens::make(ShareTokens::SHOWCASE);
            $showcase->forceFill(['token_hash' => $t['hash'], 'token_encrypted' => $t['encrypted']])->save();
            $this->activity->company(ActivityEvent::ShowcaseRegenerated, $actorId, 'showcase', $showcase->id);

            return $showcase;
        });
    }

    public function delete(Showcase $showcase, string $actorId): void
    {
        DB::transaction(function () use ($showcase, $actorId): void {
            $showcase->forceFill(['deleted_by' => $actorId])->save();
            $showcase->delete();
            $this->activity->company(ActivityEvent::ShowcaseDeleted, $actorId, 'showcase', $showcase->id);
        });
    }

    /**
     * Make the showcase's rows exactly these projects in this order; whether anything changed.
     *
     * @param  list<Project>  $projects
     */
    private function syncProjects(Showcase $showcase, array $projects): bool
    {
        $rows = ShowcaseProject::query()->where('showcase_id', $showcase->id)->get()->keyBy('project_id');
        $wanted = array_map(fn (Project $p) => $p->id, $projects);
        $changed = false;
        foreach ($rows as $projectId => $row) {
            if (! in_array($projectId, $wanted, true)) {
                ShowcaseProject::query()->whereKey($row->id)->delete();
                $changed = true;
            }
        }
        foreach ($wanted as $i => $projectId) {
            $row = $rows->get($projectId);
            if ($row === null) {
                ShowcaseProject::query()->create(['showcase_id' => $showcase->id, 'project_id' => $projectId, 'position' => $i + 1]);
                $changed = true;
            } elseif ($row->position !== $i + 1) {
                $row->position = $i + 1;
                $row->save();
                $changed = true;
            }
        }

        return $changed;
    }

    /** @param  list<Project>  $projects */
    private static function live(array $projects): void
    {
        foreach ($projects as $project) {
            if ($project->trashed()) {
                throw new ProjectArchived;
            }
        }
    }
}
