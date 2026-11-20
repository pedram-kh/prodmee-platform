<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\DocumentPages;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\ImageUrls;
use App\Domain\Platform\Services\UploadState;
use App\Domain\Platform\Services\UploadTicket;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * A project's cover (P2-03, D8, D15, P9): an image on the image path (decoded, two WebP variants:
 * `sm` the card's 640 × 280 strip, `lg` the hero within 1,600 × 900). The upload carries its project
 * (the file's context); when the worker has it ready, the cover is set (in the owner company) and the
 * previous cover removed (soft). Logged at confirm, so a partner's change is in both logs.
 * A partner with edit may set a new cover; only the owner's people remove it (the plan's D7 reading).
 */
final class ProjectCover
{
    public const COLLECTION = 'project_cover';

    public function __construct(private readonly Files $files, private readonly Activity $activity) {}

    public function requestUpload(Project $project, string $type, int $bytes, string $actorId): UploadTicket
    {
        $this->live($project);

        return $this->files->requestUpload(self::COLLECTION, $type, $bytes, $actorId, null, ['project' => $project->id]);
    }

    public function confirm(Project $project, string $uploadId, string $actorId): UploadState
    {
        $this->live($project);

        return DB::transaction(function () use ($project, $uploadId, $actorId): UploadState {
            $state = $this->files->confirmUpload(self::COLLECTION, $uploadId, $actorId);
            $this->activity->company(ActivityEvent::ProjectCoverSet, $actorId, 'project', $project->id);

            return $state;
        });
    }

    /**
     * Registered with Files: runs in the processing job, inside the cover's (owner) company.
     *
     * @param  array<string, string>  $context
     */
    public function ready(string $fileId, string $companyId, ?string $uploadedBy, array $context): void
    {
        $previous = DB::transaction(function () use ($fileId, $context): ?string {
            $project = isset($context['project']) ? Project::query()->withTrashed()->lockForUpdate()->find($context['project']) : null;
            if ($project === null) {
                return $fileId;
            }
            $previous = $project->cover_file_id;
            $project->forceFill(['cover_file_id' => $fileId])->save();

            return $previous;
        });
        if ($previous !== null && $previous !== $fileId) {
            $this->files->remove(self::COLLECTION, $previous);
        } elseif ($previous === $fileId) {
            // The project is gone: the file is never shown; prune removes it.
            $this->files->remove(self::COLLECTION, $fileId);
        }
    }

    /**
     * P2-06 C-S6 (QC6 = C, DC-10 = A): a page of one of the project's PDFs as its cover. The worker
     * renders it at 1,600 px and the image pipeline processes it; when ready it is set as above.
     * False when that page cannot be rendered (not a readable PDF, or no such page).
     */
    public function fromPage(Project $project, DocumentFacts $document, int $page, string $actorId): bool
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }

        return app(DocumentPages::class)->requestPageAsImage($document, $page, self::COLLECTION, $actorId, ['project' => $project->id]);
    }

    public function remove(Project $project, string $actorId): void
    {
        $this->live($project);
        $previous = $project->cover_file_id;
        if ($previous === null) {
            return;
        }
        DB::transaction(function () use ($project, $actorId): void {
            $project->forceFill(['cover_file_id' => null])->save();
            $this->activity->company(ActivityEvent::ProjectCoverRemoved, $actorId, 'project', $project->id);
        });
        $this->files->remove(self::COLLECTION, $previous);
    }

    /** The cover's URLs, signed by key convention from the project's own company (no file row read; X10's way). */
    public function urls(Project $project): ?ImageUrls
    {
        return $project->cover_file_id === null ? null : $this->files->imageUrlsOfReadyFile(self::COLLECTION, $project->company_id, $project->cover_file_id);
    }

    /**
     * Which of these files are some project's cover (prune never removes them).
     *
     * @param  list<string>  $fileIds
     * @return list<string>
     */
    public function inUse(array $fileIds): array
    {
        /** @var list<string> $ids */
        $ids = Project::query()->withTrashed()->whereIn('cover_file_id', $fileIds)->pluck('cover_file_id')->all();

        return $ids;
    }

    private function live(Project $project): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
    }
}
