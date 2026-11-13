<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Disables an account and revokes every token it holds, in one transaction (P1-01, D7).
 * Returns the number of tokens revoked.
 */
final class DisableUser
{
    public function __construct(private readonly Activity $activity) {}

    public function __invoke(User $user): int
    {
        $revoked = DB::transaction(function () use ($user): int {
            $user->forceFill(['status' => UserStatus::Disabled])->save();

            $deleted = $user->tokens()->delete();
            $revoked = is_int($deleted) ? $deleted : 0;
            $this->activity->account(ActivityEvent::AccountDisabled, $user->id, null, ['tokens_revoked' => $revoked]);

            return $revoked;
        });

        Log::info('auth.user.disabled', ['user_id' => $user->id, 'tokens_revoked' => $revoked]);

        return $revoked;
    }
}
