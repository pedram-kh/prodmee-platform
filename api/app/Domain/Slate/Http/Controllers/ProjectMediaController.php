<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Platform\Services\Exceptions\StorageFull;
use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadNotVideo;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\Http\UploadStateResource;
use App\Domain\Slate\Actions\ManageDocuments;
use App\Domain\Slate\Actions\ManageLinks;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\MediaLinkRequest;
use App\Domain\Slate\Http\Requests\VideoCompleteRequest;
use App\Domain\Slate\Http\Requests\VideoPartsRequest;
use App\Domain\Slate\Http\Requests\VideoUploadRequest;
use App\Domain\Slate\Http\Resources\LinkResource;
use App\Domain\Slate\Http\Resources\PlaybackResource;
use App\Domain\Slate\Http\Resources\PlaybackView;
use App\Domain\Slate\Http\Resources\VideoPartsResource;
use App\Domain\Slate\Http\Resources\VideoPartsView;
use App\Domain\Slate\Http\Resources\VideoTicketResource;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\ProjectDocuments;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Post-production and delivery media (P2-05, D-B6, DB-6, QB7 = B, QB8 = B): videos uploaded in parts
 * and played in the page, and viewing links. The company and its partners only (an external: 404).
 * Writes as documents: anyone internal on the project and a partner with edit (setter S7; its upload
 * is the owner's file and counts against the owner's quota, C5).
 */
final class ProjectMediaController extends SlateController
{
    public function __construct(
        private readonly ManageDocuments $documents,
        private readonly ProjectDocuments $read,
        private readonly ManageLinks $links,
        private readonly ProjectAccess $access,
        private readonly PartnerAccess $partners,
        private readonly PartnerWrite $writes,
        private readonly Files $files,
    ) {}

    /** Start a video upload in parts; 422 storage_full when it would pass the company's quota. */
    #[ApiErrors(RateLimited::class, StorageFull::class, UploadTooLarge::class, UploadWrongType::class, ProjectArchived::class)]
    public function startVideo(VideoUploadRequest $request, Project $project): JsonResponse
    {
        $this->writable($project);
        $name = $request->input('name');
        $ticket = $this->writes->run($project, fn () => $this->documents->startVideo(
            $project, $request->string('collection')->toString(), $request->string('contentType')->toString(), $request->integer('sizeBytes'), is_string($name) ? $name : null, self::actorId($request),
        ));

        return (new VideoTicketResource($ticket))->response()->setStatusCode(201);
    }

    /** Presigned PUTs for a batch of parts (at most 100). */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class)]
    public function partUrls(VideoPartsRequest $request, Project $project, string $upload): VideoPartsResource
    {
        $this->writable($project);
        $urls = $this->writes->run($project, fn () => $this->files->videoPartUrls(ProjectDocuments::FILES, $upload, self::actorId($request), $request->integer('from'), $request->integer('to')));

        return new VideoPartsResource(new VideoPartsView($urls, []));
    }

    /** The parts storage already received, to resume. */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class)]
    public function parts(Request $request, Project $project, string $upload): VideoPartsResource
    {
        $this->writable($project);
        $received = $this->writes->run($project, fn () => $this->files->videoParts(ProjectDocuments::FILES, $upload, self::actorId($request)), false);

        return new VideoPartsResource(new VideoPartsView([], $received));
    }

    /** Join the parts, check the video, add it to the collection. */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class, UploadMissing::class, UploadTooLarge::class, UploadNotVideo::class, ProjectArchived::class)]
    public function completeVideo(VideoCompleteRequest $request, Project $project, string $upload): UploadStateResource
    {
        $this->writable($project);
        $label = $request->input('label');
        $state = $this->writes->run($project, fn () => $this->documents->completeVideo(
            $project, $upload, $request->string('collection')->toString(), is_string($label) ? $label : null, $request->parts(), self::actorId($request),
        ));

        return new UploadStateResource($state);
    }

    /**
     * A URL to play a video in the page, valid 15 minutes; ask again when it expires. A video in post
     * or delivery plays for the audiences that see video (P2-05); one in Files (LEGACY-01 Q5) for
     * whoever sees Files, as its download does.
     */
    public function playback(Request $request, Project $project, string $document): PlaybackResource
    {
        $found = $this->read->find($project, $document);
        if ($found === null || ! $found['file']->ready() || ! in_array($found['file']->mimeType, $this->files->videoTypes(), true)) {
            throw new NotFoundHttpException;
        }
        if ($found['document']->collection !== 'general') {
            $this->readable($project);
        }
        $play = $this->files->videoUrl($found['file']);

        return new PlaybackResource(new PlaybackView($play['url'], $play['expiresAt']));
    }

    /** The viewing links of post or delivery, in the order added. */
    public function links(Request $request, Project $project): AnonymousResourceCollection
    {
        $this->readable($project);
        $request->validate(['collection' => ['required', 'string', 'in:post,delivery']]);

        return $this->linkList($project, $request->string('collection')->toString());
    }

    #[ApiErrors(ProjectArchived::class)]
    public function addLink(MediaLinkRequest $request, Project $project): AnonymousResourceCollection
    {
        $this->writable($project);
        $collection = $request->string('collection')->toString();
        $label = $request->input('label');
        $this->writes->run($project, fn () => $this->links->add($project, is_string($label) ? $label : null, $request->string('url')->toString(), self::actorId($request), $collection));

        return $this->linkList($project, $collection);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function removeLink(Request $request, Project $project, string $link): AnonymousResourceCollection
    {
        $this->writable($project);
        $found = $this->partners->rows($project, ProjectLink::class)->whereKey($link)->whereNotNull('collection')->first();
        if (! $found instanceof ProjectLink) {
            throw new NotFoundHttpException;
        }
        $this->writes->run($project, fn () => $this->links->remove($project, $found, self::actorId($request)));

        return $this->linkList($project, (string) $found->collection);
    }

    private function readable(Project $project): void
    {
        if (! ProjectAccess::seesVideo($this->access->audience($project))) {
            throw new NotFoundHttpException;
        }
    }

    private function writable(Project $project): void
    {
        $this->readable($project);
        Gate::authorize('manageDocuments', $project);
    }

    private function linkList(Project $project, string $collection): AnonymousResourceCollection
    {
        return LinkResource::collection($this->partners->rows($project, ProjectLink::class)
            ->where('collection', $collection)->orderBy('position')->orderBy('id')->get());
    }
}
