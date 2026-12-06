<?php

namespace App\Domain\Greenlight\Actions;

use App\Domain\Greenlight\Exceptions\ApproversMissing;
use App\Domain\Greenlight\Exceptions\ChecklistIncomplete;
use App\Domain\Greenlight\Exceptions\DocumentLimit;
use App\Domain\Greenlight\Exceptions\GreenlightExists;
use App\Domain\Greenlight\Exceptions\IntakeIncomplete;
use App\Domain\Greenlight\Exceptions\NoCommittee;
use App\Domain\Greenlight\Exceptions\NotCancellable;
use App\Domain\Greenlight\Exceptions\PoolEmpty;
use App\Domain\Greenlight\Exceptions\StageConflict;
use App\Domain\Greenlight\Exceptions\StageDecided;
use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Greenlight\Models\GreenlightChecklistItem;
use App\Domain\Greenlight\Models\GreenlightIntake;
use App\Domain\Greenlight\Models\GreenlightQuadrantDocument;
use App\Domain\Greenlight\Models\GreenlightQuadrantScore;
use App\Domain\Greenlight\Services\Intake;
use App\Domain\Greenlight\Services\Pools;
use App\Domain\Greenlight\Services\Recipients;
use App\Domain\Greenlight\Services\Rules;
use App\Domain\Greenlight\Services\Untouched;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Running a pipeline (P3-plan.md T0, T1, T5, T6 and the steps that are not transitions; prototype
 * L6421–L6473, L6184–L6190, L6088–L6105). The caller has checked the person may run it and the
 * project is live (GreenlightAccess). The intake, the check-list and the quadrants stay editable at any
 * stage (L6659, L6641); approvers only while their stage is undecided.
 */
final class RunPipeline
{
    public function __construct(
        private readonly Transitions $transitions,
        private readonly Pools $pools,
        private readonly Activity $activity,
        private readonly Recipients $recipients,
    ) {}

    /** T0: one pipeline per project, at Submission, round 1, with an empty intake form. */
    public function start(string $projectId, string $actorId): Greenlight
    {
        try {
            return DB::transaction(function () use ($projectId, $actorId): Greenlight {
                $greenlight = Greenlight::query()->create(['project_id' => $projectId, 'created_by' => $actorId]);
                GreenlightIntake::query()->create(['greenlight_id' => $greenlight->id, 'fields' => [], 'documents_provided' => []]);
                $this->activity->company(ActivityEvent::GreenlightStarted, $actorId, 'project', $projectId);

                return $greenlight->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new GreenlightExists;
        }
    }

    /**
     * CH-011 X8b (Pedram 2026-12-06): an owner or admin cancels a pipeline started by mistake, while it
     * is still at Submission with nothing entered (Untouched). It is removed, with its empty intake,
     * and the company's activity log records it. Concurrency: the pipeline's row is taken FOR UPDATE
     * first (an approver or a note being added holds a key-share lock on it, so this waits for it and
     * then sees it; one added after waits for this and finds no pipeline), then the intake's row (an
     * intake write holds it: this waits, then sees the answer). Then one conditional delete. Either the
     * cancel or the other write wins, never both.
     */
    public function cancel(Greenlight $greenlight, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $actorId): void {
            $current = Greenlight::query()->whereKey($greenlight->id)->where('stage', 'submission')->where('status', 'open')->lockForUpdate()->first();
            if (! $current instanceof Greenlight) {
                throw new NotCancellable;
            }
            GreenlightIntake::query()->where('greenlight_id', $greenlight->id)->lockForUpdate()->first();
            if (! Untouched::check($current) || ! $this->transitions->remove($current, ['stage' => 'submission', 'status' => 'open'])) {
                throw new NotCancellable;
            }
            $this->activity->company(ActivityEvent::GreenlightCancelled, $actorId, 'project', $current->project_id);
        });
    }

    /**
     * The intake form: the answers given (a blank one clears it) and, if given, the documents provided.
     *
     * @param  array<string, string|null>  $fields
     * @param  list<string>|null  $documents
     */
    public function intake(Greenlight $greenlight, array $fields, ?array $documents, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $fields, $documents, $actorId): void {
            $intake = GreenlightIntake::query()->where('greenlight_id', $greenlight->id)->lockForUpdate()->firstOrFail();
            $answers = $intake->fields;
            $changed = [];
            foreach ($fields as $key => $value) {
                $value = $value === null ? '' : trim($value);
                if (($answers[$key] ?? '') !== $value) {
                    $changed[] = $key;
                }
                if ($value === '') {
                    unset($answers[$key]);
                } else {
                    $answers[$key] = $value;
                }
            }
            $provided = $intake->documents_provided;
            if ($documents !== null) {
                $ordered = array_values(array_filter(Rules::documentsProvided(), fn (string $c) => in_array($c, $documents, true)));
                if ($ordered !== $provided) {
                    $changed[] = 'documents_provided';
                }
                $provided = $ordered;
            }
            if ($changed === []) {
                return;
            }
            $intake->forceFill([
                'fields' => $answers,
                'documents_provided' => $provided,
                'completed_at' => Intake::complete($answers) ? ($intake->completed_at ?? now()) : null,
                'updated_by' => $actorId,
            ])->save();
            $this->activity->company(ActivityEvent::GreenlightIntakeChanged, $actorId, 'project', $greenlight->project_id, ['fields' => $changed]);
        });
    }

    /** P5 = A: who manages the pipeline (an active owner, admin or member), or nobody. */
    public function manager(Greenlight $greenlight, ?string $userId, string $actorId): void
    {
        if ($userId !== null && ! $this->pools->eligible($userId)) {
            throw ValidationException::withMessages(['userId' => __('greenlight.validation.not_eligible')]);
        }
        DB::transaction(function () use ($greenlight, $userId, $actorId): void {
            $current = Greenlight::query()->whereKey($greenlight->id)->lockForUpdate()->firstOrFail();
            if ($current->manager_id === $userId) {
                return;
            }
            $current->forceFill(['manager_id' => $userId])->save();
            $this->activity->company(ActivityEvent::GreenlightManagerSet, $actorId, 'project', $greenlight->project_id);
        });
    }

    /** Name an approver of Initial review or Gut-check while that stage is undecided. */
    public function addApprover(Greenlight $greenlight, string $stage, string $userId, string $actorId): void
    {
        if (! $this->pools->eligible($userId)) {
            throw ValidationException::withMessages(['userId' => __('greenlight.validation.not_eligible')]);
        }
        DB::transaction(function () use ($greenlight, $stage, $userId, $actorId): void {
            $this->undecided($greenlight, $stage);
            if (GreenlightApprover::query()->where('greenlight_id', $greenlight->id)->where('stage', $stage)->where('user_id', $userId)->exists()) {
                return;
            }
            GreenlightApprover::query()->create(['greenlight_id' => $greenlight->id, 'stage' => $stage, 'user_id' => $userId, 'added_by' => $actorId]);
            $this->activity->company(ActivityEvent::GreenlightApproverAdded, $actorId, 'project', $greenlight->project_id, ['stage' => $stage, 'person' => $userId]);
            $this->recipients->approverNamed($greenlight, $stage, $userId, $actorId);
        });
    }

    /** Remove an approver while the stage is undecided; C2: never the last who counts once the pipeline left Submission. */
    public function removeApprover(Greenlight $greenlight, string $stage, string $userId, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $stage, $userId, $actorId): void {
            $current = $this->undecided($greenlight, $stage);
            $row = GreenlightApprover::query()->where('greenlight_id', $greenlight->id)->where('stage', $stage)->where('user_id', $userId)->first();
            if (! $row instanceof GreenlightApprover) {
                return;
            }
            $counting = $this->pools->approvers($greenlight, $stage);
            if ($current->stage !== 'submission' && in_array($userId, $counting, true) && array_diff($counting, [$userId]) === []) {
                throw new PoolEmpty;
            }
            $row->delete();
            $this->activity->company(ActivityEvent::GreenlightApproverRemoved, $actorId, 'project', $greenlight->project_id, ['stage' => $stage, 'person' => $userId]);
        });
    }

    /** T1: Submission → Initial review, with the intake complete and an approver at both approver stages. */
    public function submit(Greenlight $greenlight, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $actorId): void {
            if (! $this->transitions->lock($greenlight, ['stage' => 'submission', 'status' => 'open'])) {
                throw new StageConflict;
            }
            $intake = GreenlightIntake::query()->where('greenlight_id', $greenlight->id)->firstOrFail();
            if (! Intake::complete($intake->fields)) {
                throw new IntakeIncomplete;
            }
            if ($this->pools->approvers($greenlight, 'initial') === [] || $this->pools->approvers($greenlight, 'gutcheck') === []) {
                throw new ApproversMissing;
            }
            $this->transitions->move($greenlight, ['stage' => 'submission', 'status' => 'open'], ['stage' => 'initial', 'round' => 1, 'submitted_at' => now()]);
            $this->transitions->log($greenlight, 'submission', $greenlight->round, 'submitted', $actorId);
            $this->activity->company(ActivityEvent::GreenlightSubmitted, $actorId, 'project', $greenlight->project_id);
            $this->recipients->voteNeeded($greenlight, 'initial', $actorId);
        });
    }

    /** P3 walk D1: the person's own score (or none) and note on a quadrant; only the keys given change. */
    public function quadrant(Greenlight $greenlight, string $quadrant, bool $setScore, ?string $score, bool $setNote, ?string $note, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $quadrant, $setScore, $score, $setNote, $note, $actorId): void {
            $row = GreenlightQuadrantScore::query()->where('greenlight_id', $greenlight->id)->where('quadrant', $quadrant)->where('user_id', $actorId)->lockForUpdate()->first()
                ?? new GreenlightQuadrantScore(['greenlight_id' => $greenlight->id, 'quadrant' => $quadrant, 'user_id' => $actorId]);
            $note = $note === null ? null : (trim($note) === '' ? null : trim($note));
            $changes = [];
            if ($setScore && $row->score !== $score) {
                $changes['score'] = $score;
            }
            if ($setNote && $row->note !== $note) {
                $changes['note'] = $note;
            }
            if ($changes === []) {
                return;
            }
            $row->forceFill($changes)->save();
            $this->activity->company(ActivityEvent::GreenlightQuadrantChanged, $actorId, 'project', $greenlight->project_id, ['quadrant' => $quadrant]);
        });
    }

    /** Attach a document of the project's `greenlight` collection to a quadrant (P6 = A); twice changes nothing. */
    public function attach(Greenlight $greenlight, string $quadrant, string $documentId, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $quadrant, $documentId, $actorId): void {
            $existing = GreenlightQuadrantDocument::query()->where('greenlight_id', $greenlight->id)->where('quadrant', $quadrant)->lockForUpdate()->pluck('project_document_id')->all();
            if (in_array($documentId, $existing, true)) {
                return;
            }
            if (count($existing) >= Rules::int('quadrant_documents_max')) {
                throw new DocumentLimit;
            }
            GreenlightQuadrantDocument::query()->create(['greenlight_id' => $greenlight->id, 'quadrant' => $quadrant, 'project_document_id' => $documentId, 'added_by' => $actorId]);
            $this->activity->company(ActivityEvent::GreenlightQuadrantDocumentAdded, $actorId, 'project', $greenlight->project_id, ['quadrant' => $quadrant]);
        });
    }

    public function detach(Greenlight $greenlight, string $quadrant, string $documentId, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $quadrant, $documentId, $actorId): void {
            $deleted = GreenlightQuadrantDocument::query()->where('greenlight_id', $greenlight->id)->where('quadrant', $quadrant)->where('project_document_id', $documentId)->delete();
            if ($deleted > 0) {
                $this->activity->company(ActivityEvent::GreenlightQuadrantDocumentRemoved, $actorId, 'project', $greenlight->project_id, ['quadrant' => $quadrant]);
            }
        });
    }

    /**
     * One check-list item: the values given, explicitly (never a flip); a blank note clears it.
     *
     * @param  array{received?: string|null, result?: string|null, note?: string|null}  $values
     */
    public function checklist(Greenlight $greenlight, int $itemNo, array $values, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $itemNo, $values, $actorId): void {
            $row = GreenlightChecklistItem::query()->where('greenlight_id', $greenlight->id)->where('item_no', $itemNo)->lockForUpdate()->first()
                ?? new GreenlightChecklistItem(['greenlight_id' => $greenlight->id, 'item_no' => $itemNo]);
            $changes = [];
            foreach (['received', 'result', 'note'] as $key) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }
                $value = $values[$key] === null ? null : (trim($values[$key]) === '' ? null : trim($values[$key]));
                if ($row->getAttribute($key) !== $value) {
                    $changes[$key] = $value;
                }
            }
            if ($changes === []) {
                return;
            }
            $row->forceFill($changes + ['updated_by' => $actorId])->save();
            $this->activity->company(ActivityEvent::GreenlightChecklistChanged, $actorId, 'project', $greenlight->project_id, ['item' => $itemNo]);
        });
    }

    /** T5: Ready → Committee, with all 22 items answered (flags allowed) and a committee. */
    public function send(Greenlight $greenlight, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $actorId): void {
            if (! $this->transitions->lock($greenlight, ['stage' => 'ready', 'status' => 'open'])) {
                throw new StageConflict;
            }
            if (self::answered($greenlight) < count(Rules::checklist())) {
                throw new ChecklistIncomplete;
            }
            CommitteeMember::query()->sharedLock()->get(['id']);
            if ($this->pools->committee() === []) {
                throw new NoCommittee;
            }
            $this->transitions->move($greenlight, ['stage' => 'ready', 'status' => 'open'], ['stage' => 'committee', 'round' => 1, 'sent_at' => now()]);
            $this->transitions->log($greenlight, 'ready', $greenlight->round, 'sent_to_committee', $actorId);
            $this->activity->company(ActivityEvent::GreenlightSent, $actorId, 'project', $greenlight->project_id);
            $this->recipients->voteNeeded($greenlight, 'committee', $actorId);
        });
    }

    /** T6: needs development at Ready: one more loop and a note in the log (L6433–L6441). */
    public function needsDevelopment(Greenlight $greenlight, ?string $note, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $note, $actorId): void {
            if (! $this->transitions->loop($greenlight)) {
                throw new StageConflict;
            }
            $note = $note === null || trim($note) === '' ? null : trim($note);
            $this->transitions->log($greenlight, 'ready', $greenlight->round, 'needs_dev', $actorId, null, $note);
            $this->activity->company(ActivityEvent::GreenlightNeedsDevelopment, $actorId, 'project', $greenlight->project_id);
            $this->recipients->needsDevelopment($greenlight, $actorId);
        });
    }

    /** The number of check-list items with both a received and a result value (L6175–L6183). */
    public static function answered(Greenlight $greenlight): int
    {
        return GreenlightChecklistItem::query()->where('greenlight_id', $greenlight->id)->whereNotNull('received')->whereNotNull('result')->count();
    }

    /**
     * The approver stage is still to be decided: the pipeline is open at or before it, or not approved
     * at it (so it can be reconsidered with other approvers). Locks the pipeline's row.
     */
    private function undecided(Greenlight $greenlight, string $stage): Greenlight
    {
        $current = Greenlight::query()->whereKey($greenlight->id)->lockForUpdate()->firstOrFail();
        $before = Rules::atOrBefore($current->stage, $stage);
        if (! (($current->status === 'open' && $before) || ($current->status === 'passed' && $current->dropped_at_stage === $stage))) {
            throw new StageDecided;
        }

        return $current;
    }
}
