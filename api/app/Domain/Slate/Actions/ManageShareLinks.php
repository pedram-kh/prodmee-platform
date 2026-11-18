<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectShareLink;
use App\Domain\Slate\Services\ShareTokens;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A project's share link (P2-04, QA4, QA7, QA9, DA-T1, DA-T3, C1). One live link per project:
 * creating returns the live one if it exists; regenerating revokes it and makes a new token (the old
 * link stops at once); revoking ends it. Documents are off unless asked (C1). The token is never
 * stored plain, logged or recorded in activity.
 */
final class ManageShareLinks
{
    public function __construct(private readonly Activity $activity) {}

    public function live(Project $project): ?ProjectShareLink
    {
        return ProjectShareLink::query()->where('project_id', $project->id)->whereNull('revoked_at')->first();
    }

    /** @return array{0: ProjectShareLink, 1: bool} the live link, and whether it was created now */
    public function create(Project $project, bool $shareDocuments, ?Carbon $expiresAt, string $actorId): array
    {
        self::open($project);

        return DB::transaction(function () use ($project, $shareDocuments, $expiresAt, $actorId): array {
            Project::query()->whereKey($project->id)->lockForUpdate()->first();
            $existing = $this->live($project);
            if ($existing !== null) {
                return [$existing, false];
            }
            $link = $this->make($project, $shareDocuments, $expiresAt, $actorId);
            $this->activity->company(ActivityEvent::ProjectShareLinkCreated, $actorId, 'project', $project->id);

            return [$link, true];
        });
    }

    public function update(Project $project, ProjectShareLink $link, ?bool $shareDocuments, bool $setExpiry, ?Carbon $expiresAt, string $actorId): ProjectShareLink
    {
        self::open($project);

        return DB::transaction(function () use ($project, $link, $shareDocuments, $setExpiry, $expiresAt, $actorId): ProjectShareLink {
            if ($shareDocuments !== null) {
                $link->share_documents = $shareDocuments;
            }
            if ($setExpiry) {
                $link->expires_at = $expiresAt;
            }
            $fields = array_values(array_intersect(['share_documents', 'expires_at'], array_keys($link->getDirty())));
            if ($fields !== []) {
                $link->save();
                $this->activity->company(ActivityEvent::ProjectShareLinkChanged, $actorId, 'project', $project->id, ['fields' => $fields]);
            }

            return $link;
        });
    }

    public function regenerate(Project $project, ProjectShareLink $link, string $actorId): ProjectShareLink
    {
        self::open($project);

        return DB::transaction(function () use ($project, $link, $actorId): ProjectShareLink {
            $this->end($link, $actorId);
            $new = $this->make($project, $link->share_documents, $link->expires_at, $actorId);
            $this->activity->company(ActivityEvent::ProjectShareLinkRegenerated, $actorId, 'project', $project->id);

            return $new;
        });
    }

    public function revoke(Project $project, ProjectShareLink $link, string $actorId): void
    {
        DB::transaction(function () use ($project, $link, $actorId): void {
            $this->end($link, $actorId);
            $this->activity->company(ActivityEvent::ProjectShareLinkRevoked, $actorId, 'project', $project->id);
        });
    }

    private function make(Project $project, bool $shareDocuments, ?Carbon $expiresAt, string $actorId): ProjectShareLink
    {
        $t = ShareTokens::make(ShareTokens::SHARE);
        $link = new ProjectShareLink;
        $link->forceFill([
            'project_id' => $project->id,
            'token_hash' => $t['hash'],
            'token_encrypted' => $t['encrypted'],
            'share_documents' => $shareDocuments,
            'expires_at' => $expiresAt,
            'view_count' => 0,
            'created_by' => $actorId,
        ])->save();

        return $link;
    }

    private function end(ProjectShareLink $link, string $actorId): void
    {
        $link->forceFill(['revoked_at' => now(), 'revoked_by' => $actorId])->save();
    }

    private static function open(Project $project): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
    }
}
