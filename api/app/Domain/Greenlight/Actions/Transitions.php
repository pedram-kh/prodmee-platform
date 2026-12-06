<?php

namespace App\Domain\Greenlight\Actions;

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightEvent;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one place a pipeline's stage, status or round is written (P3-plan.md "The state machine";
 * GreenlightArchTest). Every write is one conditional UPDATE naming the state it starts from, as the
 * Slate's stage move (P2-01): zero rows changed means someone else moved first, and the caller answers
 * 409 having written nothing. Called inside the action's transaction, which also holds the decision
 * log row, the activity row and the notifications (sent after commit).
 */
final class Transitions
{
    /**
     * Take the pipeline's row lock if it is still in this state (one statement: it checks the state and
     * locks the row until the transaction ends). The lock serialises every vote, close and move.
     *
     * @param  array<string, string|int|null>  $state  column => value it must have
     */
    public function lock(Greenlight $greenlight, array $state): bool
    {
        return $this->where($greenlight, $state)->update(['updated_at' => now()]) === 1;
    }

    /**
     * Move from exactly this state to that one.
     *
     * @param  array<string, string|int|null>  $from
     * @param  array<string, mixed>  $to
     */
    public function move(Greenlight $greenlight, array $from, array $to): bool
    {
        return $this->where($greenlight, $from)->update($to + ['updated_at' => now()]) === 1;
    }

    /**
     * CH-011 X8b: the one delete of a pipeline, only from this state (its child rows go with it).
     *
     * @param  array<string, string|int|null>  $state
     */
    public function remove(Greenlight $greenlight, array $state): bool
    {
        return $this->where($greenlight, $state)->delete() === 1;
    }

    /** One more development loop, only at an open Ready stage (T6). */
    public function loop(Greenlight $greenlight): bool
    {
        return $this->where($greenlight, ['stage' => 'ready', 'status' => 'open'])->increment('dev_loops') === 1;
    }

    /**
     * A row of the decision log (append-only).
     *
     * @param  array{yes: int, no: int, abstain: int, pool: int, closed_early: bool}|null  $tally
     */
    public function log(Greenlight $greenlight, string $stage, int $round, string $event, ?string $actorId, ?array $tally = null, ?string $note = null): void
    {
        GreenlightEvent::query()->create([
            'greenlight_id' => $greenlight->id,
            'stage' => $stage,
            'round' => $round,
            'event' => $event,
            'tally' => $tally,
            'note' => $note,
            'actor_id' => $actorId,
        ]);
    }

    /**
     * @param  array<string, string|int|null>  $state
     * @return Builder<Greenlight>
     */
    private function where(Greenlight $greenlight, array $state): Builder
    {
        $query = Greenlight::query()->whereKey($greenlight->id);
        foreach ($state as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        return $query;
    }
}
