<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Support\Facades\DB;

/**
 * A platform admin enables a disabled account again (P1-07, D4). It becomes active and can sign in
 * with an email code; its old tokens stay revoked. Recorded on the account and on the platform.
 */
final class EnableUser
{
    public function __construct(private readonly Activity $activity) {}

    public function __invoke(User $user, string $actorId): bool
    {
        if ($user->status !== UserStatus::Disabled) {
            return false;
        }

        return DB::transaction(function () use ($user, $actorId): bool {
            $user->forceFill(['status' => UserStatus::Active])->save();
            $this->activity->account(ActivityEvent::AccountEnabled, $user->id, $actorId);
            $this->activity->platform(ActivityEvent::AccountEnabled, $actorId, 'user', $user->id);

            return true;
        });
    }
}
