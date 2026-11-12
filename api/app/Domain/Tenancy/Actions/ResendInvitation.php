<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Exceptions\InvitationClosed;
use App\Domain\Tenancy\Jobs\SendInvitation;
use App\Domain\Tenancy\Models\Invitation;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Log;

/**
 * Send a live invitation again (D5): a new link (the old one stops working at once), 14 more days,
 * and the resender becomes the inviter (ruling C1: re-sent under their own name).
 */
final class ResendInvitation
{
    public function __construct(private readonly CurrentCompany $current, private readonly InvitationLimits $limits) {}

    public function __invoke(Invitation $invitation, string $actorId): Invitation
    {
        if (! $invitation->isLive()) {
            throw new InvitationClosed;
        }
        $companyId = $this->current->require();
        $this->limits->ensureMayResend($invitation);
        $this->limits->ensureCompanyMaySend($companyId);

        $invitation->token_hash = null;
        $invitation->invited_by = $actorId;
        $invitation->expires_at = now()->addDays(Invitation::TTL_DAYS);
        $invitation->save();

        $this->limits->countSend($companyId);
        SendInvitation::dispatch($companyId, $invitation->id)->afterCommit();
        Log::info('company.invitation.resent', ['company_id' => $companyId, 'invitation_id' => $invitation->id, 'actor_id' => $actorId]);

        return $invitation;
    }
}
