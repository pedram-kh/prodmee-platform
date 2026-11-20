<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Platform\Services\DocumentPages;
use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\Http\UploadStateResource;
use App\Domain\Platform\Services\Http\UploadTicketResource;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Actions\ProjectCover;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\CoverUploadRequest;
use App\Domain\Slate\Http\Resources\PagesResource;
use App\Domain\Slate\Http\Resources\PagesView;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectDocuments;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A project's cover (P2-03, D8): those who manage its documents set it (a partner with edit through
 * setter S7); the owner company's people remove it. Everyone who sees the project sees the cover.
 */
final class ProjectCoverController extends SlateController
{
    public function __construct(private readonly ProjectCover $cover, private readonly PartnerWrite $writes, private readonly Files $files) {}

    /**
     * Ask to upload a new cover. Post `fields` and then the file to `url`, then confirm.
     */
    #[ApiErrors(RateLimited::class, ProjectArchived::class)]
    public function upload(CoverUploadRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('manageDocuments', $project);
        $ticket = $this->writes->run($project, fn () => $this->cover->requestUpload($project, $request->contentType(), $request->sizeBytes(), self::actorId($request)));

        return (new UploadTicketResource($ticket))->response()->setStatusCode(201);
    }

    /**
     * Confirm the cover reached storage. It is checked, then processed; poll until `ready`.
     */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class, UploadMissing::class, UploadTooLarge::class, UploadWrongType::class, ProjectArchived::class)]
    public function confirm(Request $request, Project $project, string $upload): JsonResponse
    {
        Gate::authorize('manageDocuments', $project);
        $state = $this->writes->run($project, fn () => $this->cover->confirm($project, $upload, self::actorId($request)));

        return (new UploadStateResource($state))->response()->setStatusCode(202);
    }

    /**
     * Where your cover upload stands: pending, processing, ready or rejected.
     */
    #[ApiErrors(UploadNotFound::class)]
    public function uploadState(Request $request, Project $project, string $upload): UploadStateResource
    {
        Gate::authorize('manageDocuments', $project);
        $state = $this->writes->run($project, fn () => $this->files->uploadState(ProjectCover::COLLECTION, $upload, self::actorId($request)), needsEdit: false);

        return new UploadStateResource($state);
    }

    /**
     * Remove the cover (the owner company's people).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function destroy(Request $request, Project $project): Response
    {
        Gate::authorize('removeCover', $project);
        $this->cover->remove($project, self::actorId($request));

        return response()->noContent();
    }

    /**
     * P2-06 C-S6 (QC6 = C): a PDF of the project as page thumbnails, to pick its cover from. The
     * first ask starts the rendering (`rendering`); ask again until `ready`.
     */
    public function pages(Request $request, Project $project, string $document): PagesResource
    {
        Gate::authorize('manageDocuments', $project);
        $file = app(ProjectDocuments::class)->find($project, $document)['file'] ?? throw new NotFoundHttpException;
        $pages = $this->writes->run($project, fn () => app(DocumentPages::class)->thumbnails($file));

        return new PagesResource(new PagesView($pages['status'], $pages['pages']));
    }

    /**
     * P2-06 C-S6 (QC6 = C, DC-10 = A): set the cover from a page of one of the project's PDFs. It is
     * rendered and processed in the background (202); the cover changes when it is ready.
     */
    #[ApiErrors(ProjectArchived::class)]
    public function fromPage(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('manageDocuments', $project);
        $request->validate(['documentId' => ['required', 'uuid'], 'page' => ['required', 'integer', 'min:1', 'max:10000']]);
        $file = app(ProjectDocuments::class)->find($project, $request->string('documentId')->toString())['file'] ?? throw new NotFoundHttpException;
        $started = $this->writes->run($project, fn () => $this->cover->fromPage($project, $file, $request->integer('page'), self::actorId($request)));
        if (! $started) {
            throw ValidationException::withMessages(['page' => __('slate.validation.cover_page')]);
        }

        return response()->json(['data' => ['status' => 'rendering']], 202);
    }
}
