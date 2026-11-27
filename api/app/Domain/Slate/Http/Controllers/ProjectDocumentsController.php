<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\Http\UploadStateResource;
use App\Domain\Platform\Services\Http\UploadTicketResource;
use App\Domain\Slate\Actions\ManageDocuments;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\DocumentConfirmRequest;
use App\Domain\Slate\Http\Requests\DocumentUpdateRequest;
use App\Domain\Slate\Http\Requests\DocumentUploadRequest;
use App\Domain\Slate\Http\Resources\DocumentResource;
use App\Domain\Slate\Http\Resources\DocumentView;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\ProjectDocuments;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A project's documents (P2-03, D2–D7, D14). Everyone who sees the project lists the collections
 * their audience may see (an external never sees budget documents) and asks for a document's URL
 * (60 seconds; P7 = A). Owners, admins and members on the project, and a partner with edit (setter
 * S7, through PartnerWrite), upload, label, reorder and remove; a partner removes only what its own
 * people added. A hidden or unknown document answers 404.
 */
final class ProjectDocumentsController extends SlateController
{
    public function __construct(
        private readonly ProjectDocuments $documents,
        private readonly ManageDocuments $manage,
        private readonly PartnerWrite $writes,
        private readonly ProjectAccess $access,
        private readonly Files $files,
    ) {}

    /**
     * The project's documents in the collections you may see, in the page's order. `meta.collections`
     * lists those collections and the types each accepts; `meta.perCollection` the limit.
     */
    public function index(Request $request, Project $project, Accounts $accounts): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);
        // P2-05: one section of the project page (documents by default; prepro, production, post, delivery).
        $request->validate(['section' => ['sometimes', 'string', 'in:'.implode(',', array_keys((array) config('prodmee.slate.documents.sections')))]]);
        $section = $request->string('section', 'documents')->toString();
        $list = $this->documents->of($project, null, $section);
        $user = self::user($request);
        $internal = $this->access->audience($project) === ProjectAccess::INTERNAL;
        $names = $internal ? $accounts->summaries(array_values(array_unique(array_filter(array_map(fn (array $i) => $i['document']->added_by, $list), 'is_string')))) : [];
        $manage = Gate::allows('manageDocuments', $project);
        $current = ProjectDocuments::currentPlan($list);

        $views = array_map(fn (array $i) => new DocumentView(
            $i['document'],
            $i['file'],
            $internal && $i['document']->added_by !== null ? ($names[$i['document']->added_by]->name ?? null) : null,
            $manage,
            Gate::forUser($user)->allows('removeDocument', [$project, $i['document']]),
            $i['document']->id === $current,
            // P2-06 C-S4: the owner company's people who manage documents (tenancy.md P2-06); never a
            // pitch deck, which is read as pages (live-ai run 2, L4).
            $manage && $project->partnerGrant === null && $i['document']->collection !== 'pitch_deck' && in_array($i['file']->reading, ['scanned', 'mixed'], true) && ! $i['file']->transcribed && $i['file']->pdf === 'ok',
        ), $list);

        return DocumentResource::collection($views)->additional(['meta' => [
            'collections' => $this->collections($this->access->audience($project), $section),
            'perCollection' => $this->perCollection(),
        ]]);
    }

    /**
     * Ask to upload a document into a collection. Post `fields` and then the file to `url`, then confirm.
     */
    #[ApiErrors(RateLimited::class, ProjectArchived::class)]
    public function upload(DocumentUploadRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('manageDocuments', $project);
        $this->seenCollection($project, $request->collection());
        $ticket = $this->writes->run($project, fn () => $this->manage->requestUpload(
            $project, $request->collection(), $request->contentType(), $request->sizeBytes(), $request->fileName(), self::actorId($request),
        ));

        return (new UploadTicketResource($ticket))->response()->setStatusCode(201);
    }

    /**
     * Confirm a document reached storage: it is checked, added to the collection, then processed;
     * poll the upload until `ready` (or `rejected`, when it is also taken off the list).
     */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class, UploadMissing::class, UploadTooLarge::class, UploadWrongType::class, ProjectArchived::class)]
    public function confirm(DocumentConfirmRequest $request, Project $project, string $upload): JsonResponse
    {
        Gate::authorize('manageDocuments', $project);
        $this->seenCollection($project, $request->string('collection')->toString());
        $label = $request->input('label');
        $state = $this->writes->run($project, fn () => $this->manage->confirm(
            $project, $upload, $request->string('collection')->toString(), is_string($label) ? $label : null, self::actorId($request),
        ));

        return (new UploadStateResource($state))->response()->setStatusCode(202);
    }

    /**
     * Where your document upload stands: pending, processing, ready or rejected (with the reason).
     */
    #[ApiErrors(UploadNotFound::class)]
    public function uploadState(Request $request, Project $project, string $upload): UploadStateResource
    {
        Gate::authorize('manageDocuments', $project);
        $state = $this->writes->run($project, fn () => $this->files->uploadState(ProjectDocuments::FILES, $upload, self::actorId($request)), needsEdit: false);

        return new UploadStateResource($state);
    }

    /**
     * Relabel a document, move it up or down in its collection, or (a shooting plan) pin it as current.
     */
    #[ApiErrors(ProjectArchived::class)]
    public function update(DocumentUpdateRequest $request, Project $project, string $document): Response
    {
        Gate::authorize('manageDocuments', $project);
        $found = $this->found($project, $document);
        $this->writes->run($project, function () use ($request, $project, $found): void {
            if ($request->has('label')) {
                $label = $request->input('label');
                $this->manage->relabel($project, $found, is_string($label) ? $label : null, self::actorId($request));
            }
            if ($request->filled('move')) {
                $this->manage->move($project, $found, $request->string('move')->toString(), self::actorId($request));
            }
            // P2-05 (DB-4): pin a shooting plan as current, or unpin it.
            if ($request->has('pinned')) {
                $this->manage->pin($project, $found, $request->boolean('pinned'), self::actorId($request));
            }
        });

        return response()->noContent();
    }

    /**
     * Remove a document (kept 30 days, then its file is deleted).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function destroy(Request $request, Project $project, string $document): Response
    {
        $found = $this->found($project, $document);
        Gate::authorize('removeDocument', [$project, $found]);
        $this->writes->run($project, fn () => $this->manage->remove($project, $found, self::actorId($request)));

        return response()->noContent();
    }

    /**
     * A URL to open (`inline`, PDF and images only) or download the document, valid 60 seconds.
     */
    public function url(Request $request, Project $project, string $document): JsonResponse
    {
        Gate::authorize('view', $project);
        $found = $this->documents->find($project, $document) ?? throw new NotFoundHttpException;
        if (! $found['file']->ready()) {
            throw new NotFoundHttpException;
        }
        $ttl = config('prodmee.files.document_url_ttl_seconds');
        assert(is_int($ttl));

        return response()->json(['data' => [
            'url' => $this->files->documentUrl($found['file'], $request->boolean('download')),
            'expiresAt' => now()->addSeconds($ttl)->toIso8601ZuluString(),
        ]]);
    }

    /**
     * The collections an audience sees, with the types each accepts (D2, D3, D6).
     *
     * @return list<array{key: string, types: list<string>, limit: int}>
     */
    private function collections(string $audience, string $section): array
    {
        /** @var array<string, list<string>> $types */
        $types = config('prodmee.slate.documents.collections');
        $list = [];
        foreach (ProjectAccess::documentCollections($audience, $section) as $c) {
            $list[] = ['key' => $c, 'types' => $types[$c] ?? [], 'limit' => ManageDocuments::limit($c)];
        }

        return $list;
    }

    private function perCollection(): int
    {
        $max = config('prodmee.slate.documents.per_collection');

        return is_int($max) ? $max : 20;
    }

    private function found(Project $project, string $id): ProjectDocument
    {
        return ($this->documents->find($project, $id) ?? throw new NotFoundHttpException)['document'];
    }

    /**
     * P3: a person uploads only into a collection their audience sees (a partner never into the
     * owner's `greenlight` collection, P4 = A). Every collection before P3 is seen by every audience
     * that may upload, so nothing changed for them.
     */
    private function seenCollection(Project $project, string $collection): void
    {
        if (! ProjectAccess::seesDocuments($this->access->audience($project), $collection)) {
            throw ValidationException::withMessages(['collection' => __('validation.in', ['attribute' => 'collection'])]);
        }
    }
}
