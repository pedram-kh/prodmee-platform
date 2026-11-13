<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Tenancy\Exceptions\InvitationClosed;
use App\Domain\Tenancy\Models\Invitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Close a live invitation; its link stops working (D5). The row is kept (STANDARDS §2.5). */
final class RevokeInvitation
{
    public function __invoke(Invitation $invitation, string $actorId): Invitation
    {
        DB::transaction(function () use ($invitation, $actorId): void {
            $revoked = Invitation::query()
                ->whereKey($invitation->id)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            if ($revoked !== 1) {
                throw new InvitationClosed;
            }
            app(Activity::class)->company(ActivityEvent::InvitationRevoked, $actorId, 'invitation', $invitation->id, ['role' => $invitation->role->value]);
        });
        Log::info('company.invitation.revoked', ['company_id' => $invitation->company_id, 'invitation_id' => $invitation->id, 'actor_id' => $actorId]);

        return $invitation->refresh();
    }
}
