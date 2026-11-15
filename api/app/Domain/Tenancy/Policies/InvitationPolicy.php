<?php

namespace App\Domain\Tenancy\Policies;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Invitation;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Invitations of the current company (D4, D5, P7 = A): owners and admins list, create, resend and
 * revoke; only owners do so for an owner invitation.
 */
final class InvitationPolicy
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function viewAny(Authenticatable $user): bool
    {
        return $this->actorRole()?->manages() === true;
    }

    public function create(Authenticatable $user, CompanyRole $role): bool
    {
        $actor = $this->actorRole();

        return $actor !== null && $actor->manages() && $actor->mayHandle($role);
    }

    public function resend(Authenticatable $user, Invitation $invitation): bool
    {
        return $this->create($user, $invitation->role);
    }

    public function revoke(Authenticatable $user, Invitation $invitation): bool
    {
        return $this->create($user, $invitation->role);
    }

    private function actorRole(): ?CompanyRole
    {
        $role = $this->current->role();

        return $role === null ? null : CompanyRole::tryFrom($role);
    }
}
