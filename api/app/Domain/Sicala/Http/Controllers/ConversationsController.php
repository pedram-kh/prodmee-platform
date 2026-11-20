<?php

namespace App\Domain\Sicala\Http\Controllers;

use App\Domain\Sicala\Conversations\Attachments;
use App\Domain\Sicala\Conversations\ChatFiles;
use App\Domain\Sicala\Conversations\Conversations;
use App\Domain\Sicala\Conversations\ToolRuns;
use App\Domain\Sicala\Conversations\Transcript;
use App\Domain\Sicala\Conversations\TurnRunner;
use App\Domain\Sicala\Enums\ConversationStatus;
use App\Domain\Sicala\Enums\ToolRunStatus;
use App\Domain\Sicala\Exceptions\CapReached;
use App\Domain\Sicala\Exceptions\NotConfigured;
use App\Domain\Sicala\Exceptions\ProposalClosed;
use App\Domain\Sicala\Exceptions\SicalaBusy;
use App\Domain\Sicala\Exceptions\SicalaDisabled;
use App\Domain\Sicala\Http\Requests\RenameConversationRequest;
use App\Domain\Sicala\Http\Requests\SendMessageRequest;
use App\Domain\Sicala\Http\Resources\ConversationDetailResource;
use App\Domain\Sicala\Http\Resources\ConversationResource;
use App\Domain\Sicala\Http\Resources\DocumentCostResource;
use App\Domain\Sicala\Http\Resources\DocumentCostView;
use App\Domain\Sicala\Services\DocumentCost;
use App\Domain\Sicala\Stream\Emitter;
use App\Domain\Sicala\Stream\SicalaStream;
use App\Domain\Sicala\Support\ScopeResolver;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Sícala conversations (P1-06, D7, D8, C7). The same controller serves the company routes
 * (/company/sicala/…, inside the current company) and the personal ones (/me/sicala/…). A
 * conversation of another person, or of the same person in another company, answers 404.
 */
final class ConversationsController extends Controller
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly Conversations $conversations,
        private readonly ToolRuns $runs,
        private readonly TurnRunner $turns,
        private readonly Transcript $transcript,
        private readonly Attachments $attachments,
        private readonly ChatFiles $chatFiles,
    ) {}

    /**
     * P2-06 C-S4 (QC10 = A): what reading these documents of a project would cost, before the person
     * sends them: `large` when over 30 pages or 50,000 characters (the panel shows a note then),
     * `firstMicros` for the first message and `cachedMicros` for each next one (USD millionths),
     * and the documents that would not be read (`notRead`: scanned or password-protected PDFs).
     */
    #[ApiErrors(SicalaDisabled::class)]
    public function estimate(Request $request, DocumentCost $cost): DocumentCostResource
    {
        $scope = $this->scopes->scope($request);
        $this->turns->ensureEnabled($scope);
        $request->validate([
            'projectId' => ['required', 'uuid'],
            'documentIds' => ['required', 'array', 'min:1', 'max:20'],
            'documentIds.*' => ['required', 'uuid'],
        ]);
        $ids = array_values(array_filter((array) $request->input('documentIds'), 'is_string'));
        $documents = $this->attachments->documents($request->string('projectId')->toString(), $ids);

        return new DocumentCostResource(DocumentCostView::of($cost->estimate($documents, $this->turns->model($scope))));
    }

    /**
     * Your conversations, most recent first.
     */
    #[ApiErrors(SicalaDisabled::class)]
    public function index(Request $request): AnonymousResourceCollection
    {
        $scope = $this->scopes->scope($request);
        $this->turns->ensureEnabled($scope);

        return ConversationResource::collection($this->conversations->list($scope));
    }

    /**
     * Start a conversation.
     */
    #[ApiErrors(SicalaDisabled::class)]
    public function store(Request $request): JsonResponse
    {
        $scope = $this->scopes->scope($request);
        $this->turns->ensureEnabled($scope);

        return (new ConversationResource($this->conversations->create($scope)))->response()->setStatusCode(201);
    }

    /**
     * A conversation with its messages and tool runs.
     */
    #[ApiErrors(SicalaDisabled::class)]
    public function show(Request $request, string $conversation): ConversationDetailResource
    {
        $scope = $this->scopes->scope($request);
        $this->turns->ensureEnabled($scope);
        $found = $this->conversations->find($scope, $conversation);

        return new ConversationDetailResource($found, $this->transcript->items($found, $this->scopes->context($request, $scope)));
    }

    /**
     * Rename a conversation.
     */
    public function update(RenameConversationRequest $request, string $conversation): ConversationResource
    {
        $scope = $this->scopes->scope($request);
        $found = $this->conversations->find($scope, $conversation);
        $found->title = $request->title();
        $found->title_source = 'renamed';
        $found->save();

        return new ConversationResource($found);
    }

    /**
     * Delete a conversation (removed for good after 30 days).
     */
    public function destroy(Request $request, string $conversation): Response
    {
        $this->conversations->find($this->scopes->scope($request), $conversation)->delete();

        return response()->noContent();
    }

    /**
     * Send a message. The answer is a text/event-stream: message.start, text.delta, tool.status,
     * tool.proposal, conversation.title, error and message.end events, with `: ping` keep-alives.
     */
    #[ApiErrors(SicalaDisabled::class, NotConfigured::class, CapReached::class, SicalaBusy::class)]
    public function send(SendMessageRequest $request, string $conversation): StreamedResponse
    {
        $scope = $this->scopes->scope($request);
        $context = $this->scopes->context($request, $scope);
        $found = $this->conversations->find($scope, $conversation);
        $text = $request->text();
        $screen = $request->screen();
        $projectId = $request->projectId();
        // P2-03 (D11): checked before the conversation is locked, so a refusal leaves it as it was.
        $documents = $projectId !== null && $request->documentIds() !== [] && $scope->isCompany() ? $this->attachments->references($projectId, $request->documentIds()) : [];
        // P2-06 C-S5: files of this conversation, the owner's own (company conversations only).
        if ($request->fileIds() !== [] && $scope->isCompany()) {
            $documents = [...$documents, ...$this->chatFiles->references($found, $request->fileIds())];
        }
        $context = $context->inConversation($found->id);
        $key = $this->turns->prepare($scope, $found, [ConversationStatus::Idle, ConversationStatus::AwaitingConfirmation]);

        return SicalaStream::response(fn (Emitter $out) => $this->turns->send($scope, $context, $found, $text, $screen, $key, $out, $projectId, $documents));
    }

    /**
     * Confirm a proposed change. It runs exactly as proposed (no input is read from this request),
     * after its policy and validation are checked again; Sícala then continues on the stream.
     */
    #[ApiErrors(SicalaDisabled::class, NotConfigured::class, CapReached::class, SicalaBusy::class, ProposalClosed::class)]
    public function confirm(Request $request, string $run): StreamedResponse
    {
        return $this->decide($request, $run, true);
    }

    /**
     * Reject a proposed change: nothing changes, and Sícala is told so on the stream.
     */
    #[ApiErrors(SicalaDisabled::class, NotConfigured::class, CapReached::class, SicalaBusy::class, ProposalClosed::class)]
    public function reject(Request $request, string $run): StreamedResponse
    {
        return $this->decide($request, $run, false);
    }

    private function decide(Request $request, string $runId, bool $confirm): StreamedResponse
    {
        $scope = $this->scopes->scope($request);
        $context = $this->scopes->context($request, $scope);
        $run = $this->runs->find($scope, $runId);
        if ($run->status !== ToolRunStatus::Proposed) {
            throw new ProposalClosed;
        }
        $conversation = $this->conversations->find($scope, $run->conversation_id);
        $context = $context->inConversation($conversation->id);
        $key = $this->turns->prepare($scope, $conversation, [ConversationStatus::AwaitingConfirmation]);
        try {
            // C1: the stored proposal only; nothing from this request reaches the tool.
            $decided = $confirm ? $this->runs->confirm($scope, $context, $run) : $this->runs->reject($scope, $run);
        } catch (Throwable $e) {
            $this->turns->release($conversation, ConversationStatus::Idle);
            throw $e;
        }

        return SicalaStream::response(fn (Emitter $out) => $this->turns->resume($scope, $context, $conversation, $decided, $key, $out));
    }
}
