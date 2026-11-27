<?php

namespace App\Domain\Greenlight\Actions;

use App\Domain\Greenlight\Exceptions\NoVotes;
use App\Domain\Greenlight\Exceptions\QuadrantsUnscored;
use App\Domain\Greenlight\Exceptions\QuorumMissing;
use App\Domain\Greenlight\Exceptions\StageConflict;
use App\Domain\Greenlight\Exceptions\VoteClosed;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightQuadrantScore;
use App\Domain\Greenlight\Models\GreenlightVote;
use App\Domain\Greenlight\Services\Pools;
use App\Domain\Greenlight\Services\Recipients;
use App\Domain\Greenlight\Services\Rules;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Votes and decisions (P3-plan.md T2–T4, T7, T8; prototype `glStageVote`, `glStageDecide` L6301–L6337,
 * with P3's rulings).
 *
 * - **The rules:** at Initial review and Gut-check one yes passes (L6317); at Quadrant and Committee
 *   yes must outnumber no. Abstentions count as having voted, never in the comparison; a tie or all
 *   abstentions is not approved. Only the votes of the current round by the current pool count.
 * - **Decided** when everyone in the pool has voted, or closed early by a manager: after one vote at
 *   an approver stage; at Quadrant and Committee only once more than half the pool has voted (P3,
 *   quorum ruling; 409 greenlight_quorum_missing). Quadrant's vote opens only once all four quadrants
 *   are scored (the prototype's lock, enforced here for the route and Sícala alike).
 * - **Reopen** (greenlit) and **reconsider** (not approved) start a new round; the old round's votes
 *   are kept and shown, never counted (P3 = A).
 * - **Concurrency:** each starts with Transitions::lock on the exact (stage, round, status), so two
 *   votes, a vote and a close, or two closes are serialised by the row lock; whatever finds the state
 *   moved answers 409 and writes nothing (ConcurrentVoteTest, ConcurrentVoteCloseTest, ConcurrentCloseTest).
 */
final class Voting
{
    public function __construct(
        private readonly Transitions $transitions,
        private readonly Pools $pools,
        private readonly Activity $activity,
        private readonly Recipients $recipients,
    ) {}

    /** T2: cast or change a vote at the open stage, as a member of its pool; decide if everyone has voted. */
    public function vote(Greenlight $greenlight, string $stage, int $round, string $value, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $stage, $round, $value, $actorId): void {
            if (! Pools::isVotingStage($stage) || ! $this->transitions->lock($greenlight, ['stage' => $stage, 'round' => $round, 'status' => 'open'])) {
                throw new VoteClosed;
            }
            $pool = $this->pools->of($greenlight, $stage);
            if (! in_array($actorId, $pool, true)) {
                throw new AuthorizationException;
            }
            $this->scored($greenlight, $stage);
            GreenlightVote::query()->upsert(
                [['greenlight_id' => $greenlight->id, 'stage' => $stage, 'round' => $round, 'user_id' => $actorId, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]],
                ['greenlight_id', 'stage', 'round', 'user_id'],
                ['value', 'updated_at'],
            );
            $this->activity->company(ActivityEvent::GreenlightVoted, $actorId, 'project', $greenlight->project_id, ['stage' => $stage, 'round' => $round, 'value' => $value]);
            $tally = $this->tally($greenlight, $stage, $round, $pool);
            if (count($pool) <= $tally['yes'] + $tally['no'] + $tally['abstain']) {
                $this->decide($greenlight, $stage, $round, $tally, $actorId);
            }
        });
    }

    /** T4: a manager closes the open stage now. */
    public function close(Greenlight $greenlight, string $stage, int $round, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $stage, $round, $actorId): void {
            if (! Pools::isVotingStage($stage) || ! $this->transitions->lock($greenlight, ['stage' => $stage, 'round' => $round, 'status' => 'open'])) {
                throw new VoteClosed;
            }
            $this->scored($greenlight, $stage);
            $pool = $this->pools->of($greenlight, $stage);
            $tally = $this->tally($greenlight, $stage, $round, $pool, closedEarly: true);
            $voted = $tally['yes'] + $tally['no'] + $tally['abstain'];
            if ($voted === 0) {
                throw new NoVotes;
            }
            if (! Pools::isApproverStage($stage) && $voted * 2 <= count($pool)) {
                throw new QuorumMissing;
            }
            $this->decide($greenlight, $stage, $round, $tally, $actorId);
        });
    }

    /** T7: a greenlit pipeline's committee vote opens again, in a new round. */
    public function reopen(Greenlight $greenlight, int $round, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $round, $actorId): void {
            $moved = $this->transitions->move($greenlight, ['stage' => 'committee', 'status' => 'greenlit', 'round' => $round], [
                'status' => 'open', 'round' => $round + 1, 'decided_at' => null,
            ]);
            if (! $moved) {
                throw new StageConflict;
            }
            $this->transitions->log($greenlight, 'committee', $round + 1, 'reopened', $actorId);
            $this->activity->company(ActivityEvent::GreenlightReopened, $actorId, 'project', $greenlight->project_id, ['round' => $round + 1]);
            $this->recipients->voteNeeded($greenlight, 'committee', $actorId);
        });
    }

    /** T8: a pipeline not approved at a stage is voted on again at that stage, in a new round. */
    public function reconsider(Greenlight $greenlight, string $stage, int $round, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $stage, $round, $actorId): void {
            $moved = $this->transitions->move($greenlight, ['stage' => $stage, 'status' => 'passed', 'round' => $round, 'dropped_at_stage' => $stage], [
                'status' => 'open', 'round' => $round + 1, 'dropped_at_stage' => null, 'decided_at' => null,
            ]);
            if (! $moved) {
                throw new StageConflict;
            }
            $this->transitions->log($greenlight, $stage, $round + 1, 'reconsidered', $actorId);
            $this->activity->company(ActivityEvent::GreenlightReconsidered, $actorId, 'project', $greenlight->project_id, ['stage' => $stage, 'round' => $round + 1]);
            $this->recipients->voteNeeded($greenlight, $stage, $actorId);
        });
    }

    /**
     * The current round's votes by the current pool.
     *
     * @param  list<string>  $pool
     * @return array{yes: int, no: int, abstain: int, pool: int, closed_early: bool}
     */
    public function tally(Greenlight $greenlight, string $stage, int $round, array $pool, bool $closedEarly = false): array
    {
        $yes = $no = $abstain = 0;
        if ($pool !== []) {
            foreach (GreenlightVote::query()->where('greenlight_id', $greenlight->id)->where('stage', $stage)->where('round', $round)->whereIn('user_id', $pool)->get(['value']) as $vote) {
                match ($vote->value) {
                    'yes' => $yes++,
                    'no' => $no++,
                    default => $abstain++,
                };
            }
        }

        return ['yes' => $yes, 'no' => $no, 'abstain' => $abstain, 'pool' => count($pool), 'closed_early' => $closedEarly];
    }

    /** Whether this tally approves the stage (the rules above). */
    public static function passes(string $stage, int $yes, int $no): bool
    {
        return Pools::isApproverStage($stage) ? $yes >= 1 : $yes > $no;
    }

    /**
     * T3: move on, greenlight, or not approved, with the exact state the lock found.
     *
     * @param  array{yes: int, no: int, abstain: int, pool: int, closed_early: bool}  $tally
     */
    private function decide(Greenlight $greenlight, string $stage, int $round, array $tally, string $actorId): void
    {
        $from = ['stage' => $stage, 'round' => $round, 'status' => 'open'];
        $pass = self::passes($stage, $tally['yes'], $tally['no']);
        $next = Rules::next($stage);

        if ($pass && $stage !== 'committee' && $next !== null) {
            $moved = $this->transitions->move($greenlight, $from, ['stage' => $next, 'round' => 1]);
            $event = 'approved';
            $outcome = 'approved';
        } elseif ($pass) {
            $moved = $this->transitions->move($greenlight, $from, ['status' => 'greenlit', 'decided_at' => now()]);
            $event = 'greenlit';
            $outcome = 'greenlit';
        } else {
            $moved = $this->transitions->move($greenlight, $from, ['status' => 'passed', 'dropped_at_stage' => $stage, 'decided_at' => now()]);
            $event = 'rejected';
            $outcome = 'passed';
        }
        if (! $moved) {
            throw new VoteClosed;
        }
        $this->transitions->log($greenlight, $stage, $round, $event, $actorId, $tally);
        $this->activity->company(ActivityEvent::GreenlightDecided, $actorId, 'project', $greenlight->project_id, [
            'stage' => $stage, 'round' => $round, 'outcome' => $outcome,
            'yes' => $tally['yes'], 'no' => $tally['no'], 'abstain' => $tally['abstain'], 'closed_early' => $tally['closed_early'],
        ]);
        if ($outcome === 'approved') {
            if (Pools::isVotingStage((string) $next)) {
                $this->recipients->voteNeeded($greenlight, (string) $next, $actorId);
            }
        } else {
            $this->recipients->decided($greenlight, $stage, $outcome, $actorId);
        }
    }

    /**
     * P3 walk D4: Quadrant's vote opens once each of the four quadrants has at least one score by a
     * person who still counts (an active owner, admin or member); the prototype's "all four scored"
     * (L6458, L6641) with each person's own score.
     */
    private function scored(Greenlight $greenlight, string $stage): void
    {
        if ($stage === 'quadrant' && ! self::quadrantsScored($greenlight, $this->pools)) {
            throw new QuadrantsUnscored;
        }
    }

    public static function quadrantsScored(Greenlight $greenlight, Pools $pools): bool
    {
        $rows = GreenlightQuadrantScore::query()->where('greenlight_id', $greenlight->id)->whereNotNull('score')->whereNotNull('user_id')->get(['quadrant', 'user_id']);
        $counting = $pools->counting(array_values(array_unique(array_map(fn (GreenlightQuadrantScore $r) => (string) $r->user_id, $rows->all()))));
        $scored = array_unique(array_map(fn (GreenlightQuadrantScore $r) => $r->quadrant, array_filter($rows->all(), fn (GreenlightQuadrantScore $r) => in_array($r->user_id, $counting, true))));

        return array_diff(Rules::quadrants(), $scored) === [];
    }
}
