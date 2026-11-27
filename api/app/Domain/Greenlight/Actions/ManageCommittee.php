<?php

namespace App\Domain\Greenlight\Actions;

use App\Domain\Greenlight\Exceptions\PoolEmpty;
use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Services\Pools;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The company's greenlight committee (P3; prototype L6257–L6274, without its silent seed of three):
 * owners and admins seat an active owner, admin or member, and remove them. C2: the last member who
 * counts cannot be removed while a Quadrant or Committee vote is open in the company (409). Adding
 * twice changes nothing. The committee rows are locked for the change, and sending a pipeline to the
 * committee reads them under the same lock, so the two cannot cross.
 */
final class ManageCommittee
{
    public function __construct(
        private readonly Activity $activity,
        private readonly Notifications $notifications,
        private readonly Pools $pools,
        private readonly CurrentCompany $current,
    ) {}

    public function add(string $userId, string $actorId): void
    {
        if (! $this->pools->eligible($userId)) {
            throw ValidationException::withMessages(['userId' => __('greenlight.validation.not_eligible')]);
        }
        DB::transaction(function () use ($userId, $actorId): void {
            if (CommitteeMember::query()->where('user_id', $userId)->exists()) {
                return;
            }
            try {
                DB::transaction(fn () => CommitteeMember::query()->create(['user_id' => $userId, 'added_by' => $actorId]));
            } catch (UniqueConstraintViolationException) {
                return;
            }
            $this->activity->company(ActivityEvent::GreenlightCommitteeAdded, $actorId, 'user', $userId, ['person' => $userId]);
            $this->notifications->notify(NotificationType::GreenlightCommitteeAdded, $userId, $actorId, $this->current->require());
        });
    }

    public function remove(string $userId, string $actorId): void
    {
        DB::transaction(function () use ($userId, $actorId): void {
            $seats = CommitteeMember::query()->lockForUpdate()->orderBy('id')->get();
            $seat = $seats->firstWhere('user_id', $userId);
            if (! $seat instanceof CommitteeMember) {
                return;
            }
            $counting = $this->pools->committee();
            $left = array_values(array_diff($counting, [$userId]));
            if ($left === [] && in_array($userId, $counting, true) && $this->committeeVoteOpen()) {
                throw new PoolEmpty;
            }
            $seat->delete();
            $this->activity->company(ActivityEvent::GreenlightCommitteeRemoved, $actorId, 'user', $userId, ['person' => $userId]);
        });
    }

    private function committeeVoteOpen(): bool
    {
        return Greenlight::query()->where('status', 'open')->whereIn('stage', (array) config('prodmee.greenlight.committee_stages'))->exists();
    }
}
