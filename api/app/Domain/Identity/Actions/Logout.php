<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sign out: revokes the token used for this request only (other devices stay signed in), and
 * records auth.signed_out in the same transaction (P1-05, D3).
 */
final class Logout
{
    public function __construct(private readonly Activity $activity) {}

    public function __invoke(User $user, PersonalAccessToken $token): void
    {
        DB::transaction(function () use ($user, $token): void {
            $token->delete();
            $this->activity->account(ActivityEvent::SignedOut, $user->id, $user->id);
        });
        Log::info('auth.logout', ['user_id' => $user->id, 'token_id' => $token->getKey()]);
    }
}
