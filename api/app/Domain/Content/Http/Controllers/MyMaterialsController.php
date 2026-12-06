<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Actions\ManageStoryDocuments;
use App\Domain\Content\Exceptions\StoryNotEditable;
use App\Domain\Content\Exceptions\TooManyMaterials;
use App\Domain\Content\Http\Requests\MaterialConfirmRequest;
use App\Domain\Content\Http\Requests\MaterialUpdateRequest;
use App\Domain\Content\Http\Requests\MaterialUploadRequest;
use App\Domain\Content\Http\Requests\VideoCompleteRequest;
use App\Domain\Content\Http\Requests\VideoPartUrlsRequest;
use App\Domain\Content\Http\Requests\VideoStartRequest;
use App\Domain\Content\Http\Resources\LinkView;
use App\Domain\Content\Http\Resources\StoryDocumentResource;
use App\Domain\Content\Http\Resources\StoryLinkResource;
use App\Domain\Content\Http\Resources\StoryVideoPartsResource;
use App\Domain\Content\Http\Resources\StoryVideoPartsView;
use App\Domain\Content\Http\Resources\StoryVideoTicketResource;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Content\Services\StoryMaterials;
use App\Domain\Platform\Services\Exceptions\StorageFull;
use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadNotVideo;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\Http\UploadStateResource;
use App\Domain\Platform\Services\Http\UploadTicketResource;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A writer's story materials (P4, run 1): upload a document or a video (in parts) into the writer's
 * own files, then it joins the story with its label, kind and Public/Gated; rename, change, move,
 * remove; open your own. At most 20 a story; 2 GB of the writer's own storage (P4 = A).
 */
final class MyMaterialsController extends ContentController
{
    public function __construct(private readonly ManageStoryDocuments $manage, private readonly Files $files) {}

    /** A story's materials in order, with each file's state (processing, ready, rejected). */
    public function index(Request $request, string $story): AnonymousResourceCollection
    {
        $found = self::ownStory($request, $story);
        $documents = StoryDocument::query()->where('story_id', $found->id)->orderBy('position')->orderBy('created_at')->get();
        $facts = $this->files->userDocuments(self::actorId($request), ManageStoryDocuments::FILES, array_values($documents->map(fn (StoryDocument $d) => $d->file_id)->all()));

        return StoryDocumentResource::collection($documents->map(fn (StoryDocument $d) => ['document' => $d, 'file' => $facts[$d->file_id] ?? null])->all());
    }

    /** Ask to upload a document. Post `fields` and then the file to `url`, then confirm. */
    #[ApiErrors(RateLimited::class, StorageFull::class, StoryNotEditable::class, TooManyMaterials::class)]
    public function upload(MaterialUploadRequest $request, string $story): JsonResponse
    {
        $name = $request->input('name');
        $ticket = $this->manage->requestUpload(self::writer($request), self::ownStory($request, $story), $request->string('contentType')->toString(), $request->integer('sizeBytes'), is_string($name) ? $name : null);

        return (new UploadTicketResource($ticket))->response()->setStatusCode(201);
    }

    /** The document reached storage: it is checked and joins the story; poll until ready. */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class, UploadMissing::class, UploadTooLarge::class, UploadWrongType::class, StoryNotEditable::class, TooManyMaterials::class)]
    public function confirm(MaterialConfirmRequest $request, string $story, string $upload): JsonResponse
    {
        $state = $this->manage->confirm(self::writer($request), self::ownStory($request, $story), $upload, $request->meta());

        return (new UploadStateResource($state))->response()->setStatusCode(202);
    }

    /** Where your upload stands: pending, processing, ready or rejected. */
    #[ApiErrors(UploadNotFound::class)]
    public function uploadState(Request $request, string $story, string $upload): UploadStateResource
    {
        self::ownStory($request, $story);

        return new UploadStateResource($this->files->uploadState(ManageStoryDocuments::FILES, $upload, self::actorId($request)));
    }

    /** Start a video in parts (MP4 or MOV, up to 5 GB). */
    #[ApiErrors(RateLimited::class, StorageFull::class, UploadTooLarge::class, UploadWrongType::class, StoryNotEditable::class, TooManyMaterials::class)]
    public function startVideo(VideoStartRequest $request, string $story): JsonResponse
    {
        $name = $request->input('name');
        $ticket = $this->manage->startVideo(self::writer($request), self::ownStory($request, $story), $request->string('contentType')->toString(), $request->integer('sizeBytes'), is_string($name) ? $name : null);

        return (new StoryVideoTicketResource($ticket))->response()->setStatusCode(201);
    }

    /** Presigned PUTs for a batch of parts (at most 100). */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class)]
    public function partUrls(VideoPartUrlsRequest $request, string $story, string $upload): StoryVideoPartsResource
    {
        self::ownStory($request, $story);
        $urls = $this->files->videoPartUrls(ManageStoryDocuments::FILES, $upload, self::actorId($request), $request->integer('from'), $request->integer('to'));

        return new StoryVideoPartsResource(new StoryVideoPartsView($urls, []));
    }

    /** The parts storage already received, to resume. */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class)]
    public function parts(Request $request, string $story, string $upload): StoryVideoPartsResource
    {
        self::ownStory($request, $story);

        return new StoryVideoPartsResource(new StoryVideoPartsView([], $this->files->videoParts(ManageStoryDocuments::FILES, $upload, self::actorId($request))));
    }

    /** Join the parts, check the video, add it to the story. */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class, UploadMissing::class, UploadTooLarge::class, UploadNotVideo::class, StoryNotEditable::class, TooManyMaterials::class)]
    public function completeVideo(VideoCompleteRequest $request, string $story, string $upload): UploadStateResource
    {
        return new UploadStateResource($this->manage->completeVideo(self::writer($request), self::ownStory($request, $story), $upload, $request->parts(), $request->meta()));
    }

    /** Rename a material, change its kind, switch Public/Gated, or move it up or down. */
    #[ApiErrors(StoryNotEditable::class)]
    public function update(MaterialUpdateRequest $request, string $story, string $document): Response
    {
        $found = self::ownStory($request, $story);
        $this->manage->update(self::writer($request), $found, $this->document($found->id, $document), $request->changes());

        return response()->noContent();
    }

    /** Remove a material (its file is kept 30 days, then deleted). */
    #[ApiErrors(StoryNotEditable::class)]
    public function destroy(Request $request, string $story, string $document): Response
    {
        $found = self::ownStory($request, $story);
        $this->manage->remove(self::writer($request), $found, $this->document($found->id, $document));

        return response()->noContent();
    }

    /** A link to open (or download) your own material: 60 seconds; a video's playback 15 minutes. */
    public function link(Request $request, string $story, string $document): StoryLinkResource
    {
        $found = self::ownStory($request, $story);
        $d = $this->document($found->id, $document);
        $file = $this->files->userDocuments(self::actorId($request), ManageStoryDocuments::FILES, [$d->file_id])[$d->file_id] ?? null;
        if ($file === null || ! $file->ready()) {
            throw new NotFoundHttpException;
        }

        return new StoryLinkResource(LinkView::of(StoryMaterials::linkFor($this->files, $file, $request->boolean('download'))));
    }

    private function document(string $storyId, string $id): StoryDocument
    {
        return StoryDocument::query()->where('story_id', $storyId)->whereKey($id)->first() ?? throw new NotFoundHttpException;
    }
}
