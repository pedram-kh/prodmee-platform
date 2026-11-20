<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\UploadState;
use App\Domain\Platform\Services\UploadTicket;
use App\Domain\Platform\Services\VideoTicket;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Services\ProjectDocuments;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A project's documents (P2-03, D2, D3, D7, D14, D15). Uploading is two calls: request (a file row and
 * a signed form; the browser posts to storage) and confirm (the first bytes are checked, then the
 * worker checks the whole file); the link is made at confirm and dropped if the worker refuses the
 * file (onRejected). A partner with edit runs every call through PartnerWrite (setter S7): the rows
 * are the owner company's, `added_as_company_id` the partner (from the grant, never input).
 */
final class ManageDocuments
{
    public function __construct(
        private readonly Files $files,
        private readonly ProjectDocuments $documents,
        private readonly Activity $activity,
        private readonly CurrentCompany $current,
    ) {}

    public function requestUpload(Project $project, string $collection, string $type, int $bytes, ?string $name, string $actorId): UploadTicket
    {
        $this->live($project);
        $this->accepts($collection, $type);
        // P2-05 (D-B6): a video goes up in parts (startVideo), never through the upload form.
        if (in_array($type, $this->files->videoTypes(), true)) {
            throw ValidationException::withMessages(['contentType' => __('slate.validation.document_video_parts')]);
        }
        $this->room($project, $collection);

        return $this->files->requestUpload(ProjectDocuments::FILES, $type, $bytes, $actorId, $name);
    }

    public function confirm(Project $project, string $uploadId, string $collection, ?string $label, string $actorId): UploadState
    {
        $this->live($project);
        $declared = $this->files->documents(ProjectDocuments::FILES, [$uploadId])[$uploadId] ?? null;
        if ($declared === null || $declared->uploadedBy !== $actorId) {
            throw ValidationException::withMessages(['upload' => __('slate.validation.document_upload')]);
        }
        $this->accepts($collection, $declared->mimeType);

        return DB::transaction(function () use ($project, $uploadId, $collection, $label, $actorId): UploadState {
            $this->room($project, $collection);
            $state = $this->files->confirmUpload(ProjectDocuments::FILES, $uploadId, $actorId);
            $position = ProjectDocument::query()->withTrashed()->where('project_id', $project->id)->where('collection', $collection)->max('position');
            ProjectDocument::query()->create([
                'project_id' => $project->id,
                'file_id' => $uploadId,
                'collection' => $collection,
                'label' => self::label($label),
                'position' => (is_numeric($position) ? (int) $position : 0) + 1,
                'added_by' => $actorId,
                'added_as_company_id' => $this->current->partnerGrant()?->partnerCompanyId,
            ]);
            $this->activity->company(ActivityEvent::ProjectDocumentAdded, $actorId, 'project', $project->id, ['collection' => $collection]);

            return $state;
        });
    }

    /**
     * P2-06 C-S5 (DC-4, place_file): why a file of this type cannot go into the collection now
     * (`project_archived`, `wrong_type`, `collection_full`), or null.
     */
    public function placeRefusal(Project $project, string $collection, string $type): ?string
    {
        /** @var array<string, list<string>> $collections */
        $collections = config('prodmee.slate.documents.collections');

        return match (true) {
            $project->trashed() => 'project_archived',
            ! in_array($type, $collections[$collection] ?? [], true) || in_array($type, $this->files->videoTypes(), true) => 'wrong_type',
            $this->documents->count($project, $collection) >= self::limit($collection) => 'collection_full',
            default => null,
        };
    }

    /**
     * P2-06 C-S5 (DC-4): a ready document of another collection (a Sícala chat file) placed into
     * the project's collection as a new file of the current company, copied server side (processed
     * again when it comes from another company: a partner's chat file, inside S7). The new link's id.
     */
    public function place(Project $project, string $collection, DocumentFacts $source, ?string $label, string $actorId): string
    {
        $this->live($project);
        $this->accepts($collection, $source->mimeType);

        return DB::transaction(function () use ($project, $collection, $source, $label, $actorId): string {
            $this->room($project, $collection);
            $fileId = $this->files->copyDocument($source, ProjectDocuments::FILES, $actorId);
            $position = ProjectDocument::query()->withTrashed()->where('project_id', $project->id)->where('collection', $collection)->max('position');
            $document = ProjectDocument::query()->create([
                'project_id' => $project->id,
                'file_id' => $fileId,
                'collection' => $collection,
                'label' => self::label($label ?? $source->originalName),
                'position' => (is_numeric($position) ? (int) $position : 0) + 1,
                'added_by' => $actorId,
                'added_as_company_id' => $this->current->partnerGrant()?->partnerCompanyId,
            ]);
            $this->activity->company(ActivityEvent::ProjectDocumentAdded, $actorId, 'project', $project->id, ['collection' => $collection]);

            return $document->id;
        });
    }

    public function relabel(Project $project, ProjectDocument $document, ?string $label, string $actorId): void
    {
        $this->live($project);
        DB::transaction(function () use ($project, $document, $label, $actorId): void {
            $document->forceFill(['label' => self::label($label)])->save();
            $this->activity->company(ActivityEvent::ProjectDocumentRelabelled, $actorId, 'project', $project->id, ['collection' => $document->collection]);
        });
    }

    /** Swap with the neighbour above or below in the same collection (P14 = A: buttons, no drag). */
    public function move(Project $project, ProjectDocument $document, string $direction, string $actorId): void
    {
        $this->live($project);
        DB::transaction(function () use ($project, $document, $direction, $actorId): void {
            $neighbour = ProjectDocument::query()->where('project_id', $project->id)->where('collection', $document->collection)
                ->where('position', $direction === 'up' ? '<' : '>', $document->position)
                ->orderBy('position', $direction === 'up' ? 'desc' : 'asc')->lockForUpdate()->first();
            if ($neighbour === null) {
                return;
            }
            [$a, $b] = [$document->position, $neighbour->position];
            $document->forceFill(['position' => $b])->save();
            $neighbour->forceFill(['position' => $a])->save();
            $this->activity->company(ActivityEvent::ProjectDocumentsReordered, $actorId, 'project', $project->id, ['collection' => $document->collection]);
        });
    }

    /**
     * Start a video upload in parts into post or delivery (P2-05, D-B6): the project live, the
     * collection takes this type, room in it; Platform checks the rate limit and the quota.
     */
    public function startVideo(Project $project, string $collection, string $type, int $bytes, ?string $name, string $actorId): VideoTicket
    {
        $this->live($project);
        $this->accepts($collection, $type);
        if (! in_array($type, $this->files->videoTypes(), true)) {
            throw ValidationException::withMessages(['contentType' => __('slate.validation.document_type')]);
        }
        $this->room($project, $collection);

        return $this->files->startVideoUpload(ProjectDocuments::FILES, $type, $bytes, $actorId, $name);
    }

    /**
     * Complete a video upload and add it to the collection (P2-05, D-B6). The parts are joined and
     * checked first (Platform); the link is made after, so a refusal leaves no link.
     *
     * @param  list<array{partNumber: int, etag: string}>  $parts
     */
    public function completeVideo(Project $project, string $uploadId, string $collection, ?string $label, array $parts, string $actorId): UploadState
    {
        $this->live($project);
        $declared = $this->files->documents(ProjectDocuments::FILES, [$uploadId])[$uploadId] ?? null;
        if ($declared === null || $declared->uploadedBy !== $actorId) {
            throw ValidationException::withMessages(['upload' => __('slate.validation.document_upload')]);
        }
        $this->accepts($collection, $declared->mimeType);
        $this->room($project, $collection);
        $state = $this->files->completeVideoUpload(ProjectDocuments::FILES, $uploadId, $actorId, $parts);

        return DB::transaction(function () use ($project, $uploadId, $collection, $label, $actorId, $state): UploadState {
            $position = ProjectDocument::query()->withTrashed()->where('project_id', $project->id)->where('collection', $collection)->max('position');
            ProjectDocument::query()->create([
                'project_id' => $project->id,
                'file_id' => $uploadId,
                'collection' => $collection,
                'label' => self::label($label),
                'position' => (is_numeric($position) ? (int) $position : 0) + 1,
                'added_by' => $actorId,
                'added_as_company_id' => $this->current->partnerGrant()?->partnerCompanyId,
            ]);
            $this->activity->company(ActivityEvent::ProjectDocumentAdded, $actorId, 'project', $project->id, ['collection' => $collection]);

            return $state;
        });
    }

    /**
     * Pin a shooting plan as current, or unpin it (P2-05, DB-4): at most one pinned per project and
     * collection (the other pin is cleared in the same transaction; the index refuses two). Without a
     * pin the newest plan is current.
     */
    public function pin(Project $project, ProjectDocument $document, bool $pinned, string $actorId): void
    {
        $this->live($project);
        if ($document->collection !== 'shooting_plans') {
            throw ValidationException::withMessages(['document' => __('slate.validation.document_not_pinnable')]);
        }
        DB::transaction(function () use ($project, $document, $pinned, $actorId): void {
            ProjectDocument::query()->where('project_id', $project->id)->where('collection', $document->collection)
                ->whereNotNull('pinned_at')->lockForUpdate()->get()
                ->each(fn (ProjectDocument $d) => $d->forceFill(['pinned_at' => null])->save());
            if ($pinned) {
                $document->forceFill(['pinned_at' => now()])->save();
            }
            $this->activity->company(ActivityEvent::ProjectDocumentPinned, $actorId, 'project', $project->id, ['collection' => $document->collection, 'pinned' => $pinned]);
        });
    }

    /** Soft removal of the link and the file (D14); files:prune removes the object later. */
    public function remove(Project $project, ProjectDocument $document, string $actorId): void
    {
        $this->live($project);
        DB::transaction(function () use ($project, $document, $actorId): void {
            $document->forceFill(['deleted_by' => $actorId])->save();
            $document->delete();
            $this->files->remove(ProjectDocuments::FILES, $document->file_id);
            $this->activity->company(ActivityEvent::ProjectDocumentRemoved, $actorId, 'project', $project->id, ['collection' => $document->collection]);
        });
    }

    private function live(Project $project): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
    }

    private function accepts(string $collection, string $type): void
    {
        /** @var array<string, list<string>> $collections */
        $collections = config('prodmee.slate.documents.collections');
        if (! in_array($type, $collections[$collection] ?? [], true)) {
            throw ValidationException::withMessages(['contentType' => __('slate.validation.document_type')]);
        }
    }

    private function room(Project $project, string $collection): void
    {
        $max = self::limit($collection);
        if ($this->documents->count($project, $collection) >= $max) {
            throw ValidationException::withMessages(['collection' => __('slate.validation.document_limit', ['max' => $max])]);
        }
    }

    /** A collection's limit (P2-05: its own, else the per-collection default). */
    public static function limit(string $collection): int
    {
        $own = config('prodmee.slate.documents.limits.'.$collection);
        $max = is_int($own) ? $own : config('prodmee.slate.documents.per_collection');
        assert(is_int($max));

        return $max;
    }

    private static function label(?string $label): ?string
    {
        $label = $label === null ? '' : trim($label);

        return $label === '' ? null : mb_substr($label, 0, 120);
    }
}
