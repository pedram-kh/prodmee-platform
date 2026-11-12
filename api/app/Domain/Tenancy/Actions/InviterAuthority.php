<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;

/**
 * Ruling C1: an invitation is only as good as its inviter's authority NOW. The inviter must still
 * be an active member of the invitation's company, with a role that may grant the invited role
 * (an owner invitation needs an active owner). A null inviter never qualifies.
 * Runs inside the invitation's company (scoped queries).
 */
final class InviterAuthority
{
    public function allows(Invitation $invitation): bool
    {
        return $this->allowedFor([$invitation])[$invitation->id];
    }

    /**
     * @param  iterable<Invitation>  $invitations
     * @return array<string, bool> keyed by invitation id
     */
    public function allowedFor(iterable $invitations): array
    {
        $list = [];
        $inviterIds = [];
        foreach ($invitations as $invitation) {
            $list[] = $invitation;
            if ($invitation->invited_by !== null) {
                $inviterIds[] = $invitation->invited_by;
            }
        }

        $memberships = Membership::query()
            ->whereIn('user_id', array_values(array_unique($inviterIds)))
            ->where('status', MembershipStatus::Active)
            ->get()
            ->keyBy('user_id');

        $allowed = [];
        foreach ($list as $invitation) {
            $inviter = $invitation->invited_by === null ? null : $memberships->get($invitation->invited_by);
            $allowed[$invitation->id] = $inviter instanceof Membership && $inviter->role->manages() && $inviter->role->mayHandle($invitation->role);
        }

        return $allowed;
    }
}
