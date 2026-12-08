<?php

namespace App\Domain\Sicala\Conversations;

use App\Domain\Content\Services\ContentGate;
use App\Domain\Platform\Services\Flags;
use App\Domain\Sicala\Enums\ConversationStatus;
use App\Domain\Sicala\Enums\MessageRole;
use App\Domain\Sicala\Enums\ToolRunStatus;
use App\Domain\Sicala\Exceptions\CapReached;
use App\Domain\Sicala\Exceptions\NotConfigured;
use App\Domain\Sicala\Exceptions\SicalaBusy;
use App\Domain\Sicala\Exceptions\SicalaDisabled;
use App\Domain\Sicala\Models\Conversation;
use App\Domain\Sicala\Models\Message;
use App\Domain\Sicala\Models\ToolRun;
use App\Domain\Sicala\Provider\ModelProvider;
use App\Domain\Sicala\Provider\ProviderFailed;
use App\Domain\Sicala\Provider\ProviderRequest;
use App\Domain\Sicala\Provider\ProviderResult;
use App\Domain\Sicala\Services\CardOrder;
use App\Domain\Sicala\Services\OpensPage;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRegistry;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Sicala\Stream\Emitter;
use App\Domain\Sicala\Stream\SicalaStream;
use App\Domain\Sicala\Support\ApiKey;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Sicala\Usage\Budget;
use App\Domain\Sicala\Usage\KeyResolver;
use App\Domain\Sicala\Usage\UsageRecorder;
use App\Domain\Sicala\Usage\UsageWatcher;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One Sícala turn (P1-06, D3, D4, D6, D8): the person's message, then rounds of model calls and tool
 * calls until the model is done, a change is proposed, or a limit is reached.
 *
 * - The history sent is the server's own (I6 T4), plus a server-built context message (C6).
 * - Read tools run at once; a write tool is only proposed and ends the turn (D4). The model may
 *   propose one change at a time; a second write in the same reply fails with
 *   `one_change_at_a_time`.
 * - Each assistant message is stored when its call finishes, and its usage row is written then, so a
 *   dropped connection never loses either (D8, D9).
 * - The cap is checked before every call (D9). At most 6 rounds per turn (P12).
 * - Logs carry ids and token counts only (C3).
 */
final class TurnRunner
{
    public function __construct(
        private readonly ModelProvider $provider,
        private readonly Conversations $conversations,
        private readonly ToolRuns $runs,
        private readonly ToolExecutor $executor,
        private readonly ToolRegistry $tools,
        private readonly ContextBuilder $context,
        private readonly KeyResolver $keys,
        private readonly Budget $budget,
        private readonly UsageRecorder $usage,
        private readonly UsageWatcher $watcher,
        private readonly TitleWriter $titles,
        private readonly Flags $flags,
        private readonly ContentGate $content,
        private readonly Attachments $attachments,
    ) {}

    /** The person is told once a turn which attached documents were not sent (C1). */
    private bool $reportedNotSent = false;

    /**
     * Everything checked before a stream starts, as ordinary HTTP errors: the company's flag, a key,
     * the cap, and the conversation's lock (one turn at a time).
     *
     * @param  list<ConversationStatus>  $from  the states the turn may start from
     */
    public function prepare(Scope $scope, Conversation $conversation, array $from): ApiKey
    {
        $this->ensureEnabled($scope);
        $key = $this->keys->for($scope) ?? throw new NotConfigured;
        if ($this->budget->reached($scope, $key->source)) {
            throw new CapReached;
        }
        // The lock: a conditional update, so two sends cannot both start. A turn stuck in
        // `responding` for 5 minutes (a crashed worker) no longer blocks the conversation.
        $claimed = $conversation->newQuery()->whereKey($conversation->id)
            ->where(fn ($q) => $q->whereIn('status', array_map(fn (ConversationStatus $s) => $s->value, $from))
                ->orWhere(fn ($q) => $q->where('status', ConversationStatus::Responding->value)->where('updated_at', '<', now()->subMinutes(5))))
            ->update(['status' => ConversationStatus::Responding->value, 'updated_at' => now()]);
        if ($claimed !== 1) {
            throw new SicalaBusy;
        }
        $conversation->refresh();

        return $key;
    }

    public function ensureEnabled(Scope $scope): void
    {
        if ($scope->companyId !== null && ! $this->flags->active('sicala.enabled', $scope->companyId)) {
            throw new SicalaDisabled;
        }
    }

    /** Releases the lock without running a turn (a refused confirm, for example). */
    public function release(Conversation $conversation, ConversationStatus $to): void
    {
        $conversation->status = $to;
        $conversation->save();
    }

    /** @param  list<array<string, string>>  $documents  reference blocks (P2-03: Attachments::references) */
    public function send(Scope $scope, ToolContext $context, Conversation $conversation, string $text, ?string $screen, ApiKey $key, Emitter $out, ?string $projectId = null, array $documents = []): void
    {
        $this->reportedNotSent = false;
        $this->guarded($conversation, $out, function () use ($scope, $context, $conversation, $text, $screen, $key, $out, $projectId, $documents): void {
            // Open proposals end when the person moves on; their tool calls still need results, in
            // the same message as the new text, results first. P2-03: attached documents (as
            // references, expanded at every call) come before the text (C5).
            $closed = $this->runs->supersede($scope, $conversation);
            $content = $closed === [] ? [] : $this->resultsFor($conversation, $closed[0]->message_id);
            array_push($content, ...$documents);
            $content[] = ['type' => 'text', 'text' => $text];
            $message = $this->conversations->addMessage($conversation, MessageRole::User, $content);
            $this->conversations->addMessage($conversation, MessageRole::Context, $this->context->blocks($scope, $screen, $projectId, $conversation->id));
            $out->event('message.start', ['conversationId' => $conversation->id, 'messageId' => $message->id]);

            $this->loop($scope, $context, $conversation, $key, $out);
        });
    }

    /** After a proposal was confirmed or rejected: its result goes to the model, which goes on. */
    public function resume(Scope $scope, ToolContext $context, Conversation $conversation, ToolRun $decided, ApiKey $key, Emitter $out): void
    {
        $this->guarded($conversation, $out, function () use ($scope, $context, $conversation, $decided, $key, $out): void {
            $out->event('tool.result', [
                'runId' => $decided->id,
                'tool' => $decided->tool,
                'status' => $decided->status->value,
                'reason' => $decided->reason,
                'error' => $decided->error_code,
            ]);
            $this->conversations->addMessage($conversation, MessageRole::ToolResults, $this->resultsFor($conversation, $decided->message_id));
            $out->event('message.start', ['conversationId' => $conversation->id, 'messageId' => null]);

            $this->loop($scope, $context, $conversation, $key, $out);
        });
    }

    /** CH-006 (TD-037): when this turn must stop (microtime). */
    private float $deadline = INF;

    /** @param  callable(): void  $turn */
    private function guarded(Conversation $conversation, Emitter $out, callable $turn): void
    {
        $conversation->status = ConversationStatus::Idle;
        $this->deadline = microtime(true) + SicalaStream::streamSeconds();
        try {
            $turn();
        } catch (Throwable $e) {
            // Never report() here: an exception's message can carry conversation text or a tool's
            // argument values (a query's bindings, for example). Its class, code and ids only (C3).
            Log::error('sicala.turn.failed', ['conversation_id' => $conversation->id, 'exception' => $e::class, 'code' => $e->getCode()]);
            $out->event('error', ['code' => 'sicala_error']);
        } finally {
            $conversation->save();
            $out->event('message.end', ['status' => $conversation->status->value]);
        }
    }

    private function loop(Scope $scope, ToolContext $context, Conversation $conversation, ApiKey $key, Emitter $out): void
    {
        $model = $this->model($scope);
        $rounds = config('prodmee.sicala.max_tool_rounds');
        $rounds = is_int($rounds) ? $rounds : 6;

        for ($round = 1; $round <= $rounds; $round++) {
            // CH-006: a keep-alive between rounds (written only after 15 s of silence), and the turn's
            // own time limit before another call.
            $out->tick();
            if ($this->tooLong($conversation, $out)) {
                return;
            }
            // TD-045 (Staging S-03): a company suspended mid-stream gets no further provider call.
            if ($scope->companyId !== null && ! app(Companies::class)->isActive($scope->companyId)) {
                Log::info('sicala.turn.stopped', ['conversation_id' => $conversation->id, 'reason' => 'company_suspended', 'round' => $round]);
                $out->event('error', ['code' => 'company_suspended']);

                return;
            }
            if ($this->budget->reached($scope, $key->source)) {
                $out->event('error', ['code' => 'sicala_cap_reached']);

                return;
            }
            $result = $this->call($scope, $context, $conversation, $key, $model, $out);
            if ($result === null) {
                return;
            }
            $assistant = $this->conversations->addMessage($conversation, MessageRole::Assistant, $result->content, $result->model, $result->stopReason);
            $this->usage->record($scope, 'sicala', $result->model, $conversation->id, $key->source, $result->usage);
            $this->watcher->after($scope, $key->source);
            Log::info('sicala.turn.call', ['conversation_id' => $conversation->id, 'model' => $result->model, 'round' => $round,
                'input_tokens' => $result->usage->inputTokens, 'output_tokens' => $result->usage->outputTokens]);

            $uses = $result->toolUses();
            if ($uses === []) {
                $this->titles->writeIfMissing($scope, $conversation, $key, $out);

                return;
            }

            $proposed = false;
            foreach ($uses as $use) {
                $proposed = $this->handleToolUse($scope, $context, $conversation, $assistant, $use, $proposed, $out) || $proposed;
                $out->tick();
            }
            if ($proposed) {
                $conversation->status = ConversationStatus::AwaitingConfirmation;

                return;
            }
            $this->conversations->addMessage($conversation, MessageRole::ToolResults, $this->resultsFor($conversation, $assistant->id));
        }
        $out->event('error', ['code' => 'sicala_too_many_steps']);
    }

    private function call(Scope $scope, ToolContext $context, Conversation $conversation, ApiKey $key, string $model, Emitter $out): ?ProviderResult
    {
        $window = config('prodmee.sicala.history_messages');
        $maxTokens = config('prodmee.sicala.max_tokens');
        $effort = config('prodmee.sicala.effort');
        // P2-03 (D11, C1, C2): attached documents are expanded now, checked again for this person.
        $expanded = $this->attachments->expand($this->conversations->history($conversation, is_int($window) ? $window : 40));
        if ($expanded['notSent'] !== [] && ! $this->reportedNotSent) {
            $out->event('documents.not_sent', ['documents' => $expanded['notSent']]);
        }
        // Re-walk fix X4: a long text document of this message was sent in part.
        if ($expanded['cut'] !== [] && ! $this->reportedNotSent) {
            $out->event('documents.cut', ['documents' => $expanded['cut']]);
        }
        $this->reportedNotSent = true;
        // Reading attached documents can take a while: keep the stream alive before the call.
        $out->tick();
        $request = new ProviderRequest(
            model: $model,
            key: $key,
            // P4 run 3: the writer's ally in the Content door; otherwise the one prompt as before.
            // CH-012 (H2c): without the Content section while content is off for the company.
            system: $scope->isContent() ? SystemPrompt::WRITER : ($this->content->forCompany($scope->companyId) ? SystemPrompt::TEXT : SystemPrompt::BASE),
            messages: $expanded['messages'],
            tools: $this->tools->definitions($context),
            maxTokens: is_int($maxTokens) ? $maxTokens : 4096,
            effort: is_string($effort) ? $effort : null,
        );
        try {
            $stream = $this->provider->stream($request);
            foreach ($stream as $piece) {
                if ($this->tooLong($conversation, $out)) {
                    // The reply so far is not kept: the person asks again, shorter (the conversation
                    // stays usable).
                    return null;
                }
                if ($piece === '') {
                    $out->tick();
                } else {
                    $out->event('text.delta', ['text' => $piece]);
                }
            }

            return $stream->getReturn();
        } catch (ProviderFailed $e) {
            // The reason, and for a 4xx Anthropic's error type and message (they name the rejected
            // field); never the request body or the key (walk fixes, item 1; C3).
            Log::warning('sicala.provider.failed', ['conversation_id' => $conversation->id, 'reason' => $e->reason, ...$e->upstreamDetail()]);
            $out->event('error', ['code' => match ($e->reason) {
                'key_invalid' => 'sicala_key_invalid',
                'rate_limited' => 'sicala_rate_limited',
                'refused' => 'sicala_refused',
                'unavailable' => 'sicala_provider_unavailable',
                default => 'sicala_error',
            }]);

            return null;
        }
    }

    /** CH-006: the turn's own limit; past it, `sicala_too_long` and no further call. */
    private function tooLong(Conversation $conversation, Emitter $out): bool
    {
        if (microtime(true) < $this->deadline) {
            return false;
        }
        Log::info('sicala.turn.stopped', ['conversation_id' => $conversation->id, 'reason' => 'too_long']);
        $out->event('error', ['code' => 'sicala_too_long']);

        return true;
    }

    /**
     * One tool call from the model. Returns whether it became the turn's proposal.
     *
     * @param  array{id: string, name: string, input: array<string, mixed>}  $use
     */
    private function handleToolUse(Scope $scope, ToolContext $context, Conversation $conversation, Message $assistant, array $use, bool $alreadyProposed, Emitter $out): bool
    {
        $check = $this->executor->check($use['name'], $use['input'], $context);
        if (! $check['ok']) {
            $run = $this->runs->record($scope, $conversation, $assistant, $use['id'], mb_substr($use['name'], 0, 48), 'read', $use['input'], ToolRunStatus::Failed, $check['reason'], null, $check['error']);
            $out->event('tool.status', ['runId' => $run->id, 'tool' => $run->tool, 'status' => 'failed', 'link' => null]);

            return false;
        }
        $tool = $check['tool'];
        if ($tool->risk() === ToolRisk::Write) {
            if ($alreadyProposed) {
                $run = $this->runs->record($scope, $conversation, $assistant, $use['id'], $tool->name(), 'write', $check['arguments'], ToolRunStatus::Failed, 'error', null, 'one_change_at_a_time');
                $out->event('tool.status', ['runId' => $run->id, 'tool' => $run->tool, 'status' => 'failed', 'link' => null]);

                return false;
            }
            // C6: the card is rendered once, from the validated arguments, and kept with the run.
            $summary = CardOrder::sort($tool->summary($check['arguments'], $context));
            $run = $this->runs->record($scope, $conversation, $assistant, $use['id'], $tool->name(), 'write', $check['arguments'], ToolRunStatus::Proposed, summary: $summary);
            $out->event('tool.proposal', ['runId' => $run->id, 'tool' => $tool->name(), 'summary' => (object) $summary]);

            return true;
        }
        $outcome = $this->executor->run($tool, $check['arguments'], $context);
        $run = $outcome['ok']
            ? $this->runs->record($scope, $conversation, $assistant, $use['id'], $tool->name(), 'read', $check['arguments'], ToolRunStatus::Executed, null, $outcome['result'])
            : $this->runs->record($scope, $conversation, $assistant, $use['id'], $tool->name(), 'read', $check['arguments'], ToolRunStatus::Failed, $outcome['reason'], null, $outcome['error']);
        // P2-06 (DC-9): a page to open, from a tool's own result, never from the model's text.
        $link = $outcome['ok'] && $tool instanceof OpensPage ? $tool->link($outcome['result']) : null;
        $out->event('tool.status', ['runId' => $run->id, 'tool' => $run->tool, 'status' => $run->status->value, 'link' => $link === null ? null : ['route' => $link['route'], 'params' => (object) $link['params'], 'label' => $link['label']]]);

        return false;
    }

    /**
     * The results of every tool call of one assistant message, as tool_result blocks (the model
     * needs a result for each call before it can go on).
     *
     * @return list<array<string, mixed>>
     */
    private function resultsFor(Conversation $conversation, string $messageId): array
    {
        $class = $conversation::toolRunClass();
        $blocks = [];
        foreach ($class::query()->where('message_id', $messageId)->orderBy('created_at')->orderBy('id')->get() as $run) {
            $blocks[] = ToolRuns::resultBlock($run);
        }

        return $blocks;
    }

    /** The company's model, or the platform default (P2 = B). */
    public function model(Scope $scope): string
    {
        $default = config('prodmee.sicala.default_model');
        $default = is_string($default) ? $default : 'claude-sonnet-5-5';
        if (! $scope->isCompany()) {
            return $default;
        }
        $chosen = app(Companies::class)->aiSettings()['model'];
        $offered = config('prodmee.sicala.models');

        return is_string($chosen) && is_array($offered) && array_key_exists($chosen, $offered) ? $chosen : $default;
    }
}
