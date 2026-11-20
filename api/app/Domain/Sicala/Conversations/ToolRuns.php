<?php

namespace App\Domain\Sicala\Conversations;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Sicala\Enums\ToolRunStatus;
use App\Domain\Sicala\Exceptions\ProposalClosed;
use App\Domain\Sicala\Models\CompanyToolRun;
use App\Domain\Sicala\Models\Conversation;
use App\Domain\Sicala\Models\Message;
use App\Domain\Sicala\Models\ToolRun;
use App\Domain\Sicala\Models\UserToolRun;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Support\Scope;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Every tool call Sícala makes or proposes, and the proposal state machine (P1-06, D4, C1):
 *
 *   proposed ─confirm→ confirmed ─run→ executed | failed
 *   proposed ─reject→ rejected (person) · ─new message→ rejected (superseded) · ─30 min→ rejected (expired)
 *
 * - The tool and its arguments are frozen when the proposal is made; confirm runs exactly these and
 *   accepts nothing from the request (C1).
 * - Confirm is a conditional update on status = proposed, so a proposal runs once.
 * - Confirm checks the tool's policy and validation again, at that moment (C1).
 * - Every transition is written to the activity log: tool name and reason only, never an argument
 *   value (C3). Logs carry ids only.
 */
final class ToolRuns
{
    public function __construct(
        private readonly Conversations $conversations,
        private readonly ToolExecutor $executor,
        private readonly Activity $activity,
    ) {}

    /**
     * Record a call (read tools: executed or failed at once; write tools: proposed).
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>|null  $result
     * @param  array<string, string>|null  $summary  the card, for a proposal (P2-06, C6)
     */
    public function record(Scope $scope, Conversation $conversation, Message $message, string $toolUseId, string $tool, string $risk, array $arguments, ToolRunStatus $status, ?string $reason = null, ?array $result = null, ?string $error = null, ?array $summary = null): ToolRun
    {
        $run = $scope->isCompany() ? new CompanyToolRun : new UserToolRun;
        $run->fill([
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
            'tool_use_id' => $toolUseId,
            'tool' => $tool,
            'risk' => $risk,
            'arguments' => $arguments,
            'summary' => $summary,
            'status' => $status,
            'reason' => $reason,
            'result' => $result,
            'error_code' => $error,
            'executed_at' => $status === ToolRunStatus::Executed ? now() : null,
        ]);
        if ($run instanceof UserToolRun) {
            $run->user_id = $scope->userId;
        }
        $run->save();

        $event = match ($status) {
            ToolRunStatus::Proposed => ActivityEvent::SicalaToolProposed,
            ToolRunStatus::Executed => ActivityEvent::SicalaToolExecuted,
            ToolRunStatus::Failed => ActivityEvent::SicalaToolFailed,
            ToolRunStatus::Confirmed => ActivityEvent::SicalaToolConfirmed,
            ToolRunStatus::Rejected => ActivityEvent::SicalaToolRejected,
        };
        // Read tools are not audited one by one (they change nothing); writes and failures are.
        if ($risk === 'write' || $status === ToolRunStatus::Failed) {
            $this->audit($scope, $event, $run);
        }

        return $run;
    }

    /** A run of one of the person's own conversations; anything else is a 404. */
    public function find(Scope $scope, string $id): ToolRun
    {
        if (! Str::isUuid($id)) {
            throw new NotFoundHttpException;
        }
        $query = $scope->isCompany() ? CompanyToolRun::query() : UserToolRun::query()->where('user_id', $scope->userId);
        $run = $query->whereKey(strtolower($id))->first();
        if ($run === null) {
            throw new NotFoundHttpException;
        }
        // The conversation's owner check (and, for company runs, the company scope): 404 otherwise.
        $this->conversations->find($scope, $run->conversation_id);

        return $run;
    }

    /**
     * Confirm a proposal and run it (C1). Returns the run as executed or failed.
     *
     * @throws ProposalClosed when it was decided already, or has expired
     */
    public function confirm(Scope $scope, ToolContext $context, ToolRun $run): ToolRun
    {
        $this->expireIfOld($scope, $run);
        $claimed = $run->newQuery()->whereKey($run->id)->where('status', ToolRunStatus::Proposed->value)
            ->update(['status' => ToolRunStatus::Confirmed->value, 'decided_by' => $scope->userId, 'decided_at' => now(), 'updated_at' => now()]);
        if ($claimed !== 1) {
            throw new ProposalClosed;
        }
        $run->refresh();
        $this->audit($scope, ActivityEvent::SicalaToolConfirmed, $run);

        // The stored tool and arguments, checked again now: door, policy and validation (C1).
        $check = $this->executor->check($run->tool, $run->arguments, $context);
        if (! $check['ok']) {
            return $this->finish($scope, $run, ['ok' => false, 'reason' => $check['reason'], 'error' => $check['error']]);
        }

        return $this->finish($scope, $run, $this->executor->run($check['tool'], $check['arguments'], $context));
    }

    /** @throws ProposalClosed */
    public function reject(Scope $scope, ToolRun $run): ToolRun
    {
        $this->expireIfOld($scope, $run);
        if (! $this->close($run, 'person', $scope->userId)) {
            throw new ProposalClosed;
        }
        $run->refresh();
        $this->audit($scope, ActivityEvent::SicalaToolRejected, $run, 'person');

        return $run;
    }

    /**
     * A new message settles every open proposal of the conversation as rejected (superseded).
     *
     * @return list<ToolRun> the runs closed, so their tool_use blocks get a result
     */
    public function supersede(Scope $scope, Conversation $conversation): array
    {
        $class = $conversation::toolRunClass();
        $closed = [];
        foreach ($class::query()->where('conversation_id', $conversation->id)->where('status', ToolRunStatus::Proposed->value)->get() as $run) {
            if ($this->close($run, 'superseded', null)) {
                $run->refresh();
                $this->audit($scope, ActivityEvent::SicalaToolRejected, $run, 'superseded');
                $closed[] = $run;
            }
        }

        return $closed;
    }

    /**
     * What the model is told about a decided run, as a tool_result block.
     *
     * @return array<string, mixed>
     */
    public static function resultBlock(ToolRun $run): array
    {
        $content = match ($run->status) {
            ToolRunStatus::Executed => ['status' => 'executed', 'result' => $run->result],
            ToolRunStatus::Rejected => ['status' => 'rejected', 'reason' => $run->reason === 'person' ? 'The person rejected this change. Nothing was changed.' : ($run->reason === 'expired' ? 'The proposal expired. Nothing was changed.' : 'The person moved on without confirming. Nothing was changed.')],
            ToolRunStatus::Failed => ['status' => 'failed', 'error' => $run->error_code],
            default => ['status' => $run->status->value],
        };

        return ['type' => 'tool_result', 'tool_use_id' => $run->tool_use_id, 'content' => (string) json_encode($content, JSON_UNESCAPED_UNICODE), 'is_error' => $run->status === ToolRunStatus::Failed];
    }

    /** @param  array{ok: true, result: array<string, mixed>}|array{ok: false, reason: string, error: string}  $outcome */
    private function finish(Scope $scope, ToolRun $run, array $outcome): ToolRun
    {
        if ($outcome['ok']) {
            $run->fill(['status' => ToolRunStatus::Executed, 'result' => $outcome['result'], 'executed_at' => now()])->save();
            $this->audit($scope, ActivityEvent::SicalaToolExecuted, $run);
        } else {
            $run->fill(['status' => ToolRunStatus::Failed, 'reason' => $outcome['reason'], 'error_code' => $outcome['error']])->save();
            $this->audit($scope, ActivityEvent::SicalaToolFailed, $run, $outcome['reason']);
        }

        return $run;
    }

    private function expireIfOld(Scope $scope, ToolRun $run): void
    {
        $minutes = config('prodmee.sicala.proposal_minutes');
        $limit = now()->subMinutes(is_int($minutes) ? $minutes : 30);
        if ($run->status === ToolRunStatus::Proposed && $run->created_at->lessThan($limit)) {
            if ($this->close($run, 'expired', null)) {
                $run->refresh();
                $this->audit($scope, ActivityEvent::SicalaToolRejected, $run, 'expired');
            }
            throw new ProposalClosed;
        }
    }

    private function close(ToolRun $run, string $reason, ?string $decidedBy): bool
    {
        return $run->newQuery()->whereKey($run->id)->where('status', ToolRunStatus::Proposed->value)
            ->update(['status' => ToolRunStatus::Rejected->value, 'reason' => $reason, 'decided_by' => $decidedBy, 'decided_at' => now(), 'updated_at' => now()]) === 1;
    }

    private function audit(Scope $scope, ActivityEvent $event, ToolRun $run, ?string $reason = null): void
    {
        $properties = ['tool' => $run->tool];
        if ($reason !== null && ($event === ActivityEvent::SicalaToolRejected || $event === ActivityEvent::SicalaToolFailed)) {
            $properties['reason'] = $reason;
        }
        if ($scope->isCompany()) {
            $this->activity->company($event, $scope->userId, 'sicala_tool_run', $run->id, $properties);
        } else {
            $this->activity->account($event, $scope->userId, $scope->userId, $properties);
        }
        Log::info($event->value, ['run_id' => $run->id, 'conversation_id' => $run->conversation_id, 'tool' => $run->tool]);
    }

    /** Whether a tool (by name) writes. */
    public static function risk(Tool $tool): string
    {
        return $tool->risk()->value;
    }
}
