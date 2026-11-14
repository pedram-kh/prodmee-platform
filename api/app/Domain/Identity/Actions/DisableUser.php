<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountGuard\LastOwnerOfCompanies;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Tenancy\Services\AdminCompanies;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Disables an account and revokes every token it holds, in one transaction (P1-01, D7).
 * Returns the number of tokens revoked.
 *
 * Refused when the account is the last active owner of any company (TD-021, P10 = A): the check
 * locks each owned company's row inside this transaction (tenancy.md X7c), so no other owner change
 * can slip in between. Used by `user:disable` and the admin console. When an admin disables it, the
 * event is also recorded on the platform.
 */
final class DisableUser
{
    public function __construct(private readonly Activity $activity, private readonly AdminCompanies $companies) {}

    /** @throws LastOwnerOfCompanies */
    public function __invoke(User $user, ?string $actorId = null): int
    {
        $revoked = DB::transaction(function () use ($user, $actorId): int {
            if ($this->companies->lastOwnerOf($user->id) !== []) {
                throw new LastOwnerOfCompanies;
            }
            $user->forceFill(['status' => UserStatus::Disabled])->save();

            $deleted = $user->tokens()->delete();
            $revoked = is_int($deleted) ? $deleted : 0;
            $this->activity->account(ActivityEvent::AccountDisabled, $user->id, $actorId, ['tokens_revoked' => $revoked]);
            if ($actorId !== null) {
                $this->activity->platform(ActivityEvent::AccountDisabled, $actorId, 'user', $user->id, ['tokens_revoked' => $revoked]);
            }

            return $revoked;
        });

        Log::info('auth.user.disabled', ['user_id' => $user->id, 'tokens_revoked' => $revoked]);

        return $revoked;
    }
}
