<?php

namespace App\Domain\Sicala\Http\Controllers;

use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Http\UploadStateResource;
use App\Domain\Platform\Services\Http\UploadTicketResource;
use App\Domain\Sicala\Conversations\ChatFiles;
use App\Domain\Sicala\Conversations\Conversations;
use App\Domain\Sicala\Conversations\TurnRunner;
use App\Domain\Sicala\Exceptions\SicalaDisabled;
use App\Domain\Sicala\Http\Requests\ChatFileUploadRequest;
use App\Domain\Sicala\Http\Resources\ChatFileResource;
use App\Domain\Sicala\Http\Resources\ChatFileView;
use App\Domain\Sicala\Models\Conversation;
use App\Domain\Sicala\Support\ScopeResolver;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Files dropped into a company Sícala conversation (P2-06 C-S5, D-C3, QC1 = A, QC2 = B): only the
 * conversation's owner reaches them (another member's conversation is a 404). Upload: ask, post the
 * file to storage, confirm, poll until ready; then send a message with `fileIds`. A file never filed
 * into a project is removed after 30 days.
 */
final class ChatFilesController
{
    public function __construct(private readonly ScopeResolver $scopes, private readonly Conversations $conversations, private readonly ChatFiles $files, private readonly TurnRunner $turns) {}

    /**
     * The conversation's files, newest first.
     */
    #[ApiErrors(SicalaDisabled::class)]
    public function index(Request $request, string $conversation): AnonymousResourceCollection
    {
        $found = $this->conversation($request, $conversation);
        $views = array_map(fn (array $i) => new ChatFileView(
            $i['file']->id,
            $i['file']->originalName,
            $i['file']->mimeType,
            $i['file']->sizeBytes,
            $i['file']->pages,
            $i['file']->status,
            $i['file']->mimeType === 'application/pdf' ? ($i['file']->pdf === 'ok' ? $i['file']->reading : $i['file']->pdf) : null,
            $i['link']->filed_at !== null,
            $i['link']->filed_at === null ? $i['link']->created_at->copy()->addDays(ChatFiles::KEEP_DAYS)->toDateString() : null,
        ), $this->files->of($found));

        return ChatFileResource::collection($views);
    }

    /**
     * Ask to upload a file into the conversation. Post `fields` and then the file to `url`, then confirm.
     */
    #[ApiErrors(SicalaDisabled::class, RateLimited::class)]
    public function upload(ChatFileUploadRequest $request, string $conversation): JsonResponse
    {
        $this->conversation($request, $conversation);
        $ticket = $this->files->requestUpload($request->contentType(), $request->sizeBytes(), $request->fileName(), $this->scopes->scope($request)->userId);

        return (new UploadTicketResource($ticket))->response()->setStatusCode(201);
    }

    /**
     * Confirm the file reached storage: it is checked and linked to the conversation, then processed;
     * poll it until `ready` (or `rejected`).
     */
    #[ApiErrors(SicalaDisabled::class, UploadNotFound::class, UploadNotPending::class, UploadMissing::class, UploadTooLarge::class, UploadWrongType::class)]
    public function confirm(Request $request, string $conversation, string $upload): JsonResponse
    {
        $found = $this->conversation($request, $conversation);

        return (new UploadStateResource($this->files->confirm($found, $upload, $this->scopes->scope($request)->userId)))->response()->setStatusCode(202);
    }

    /**
     * Where your file upload stands: pending, processing, ready or rejected (with the reason).
     */
    #[ApiErrors(SicalaDisabled::class, UploadNotFound::class)]
    public function state(Request $request, string $conversation, string $upload): UploadStateResource
    {
        $this->conversation($request, $conversation);

        return new UploadStateResource($this->files->uploadState($upload, $this->scopes->scope($request)->userId));
    }

    /** The person's own company conversation (another's is a 404), with Sícala on for the company. */
    private function conversation(Request $request, string $id): Conversation
    {
        $scope = $this->scopes->scope($request);
        $this->turns->ensureEnabled($scope);

        return $this->conversations->find($scope, $id);
    }
}
