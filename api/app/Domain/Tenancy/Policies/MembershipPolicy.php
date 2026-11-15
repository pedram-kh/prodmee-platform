<?php

namespace App\Domain\Tenancy\Policies;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Members of the current company (D4, P7 = A, P11 = A):
 * - owners, admins and members list them; externals do not;
 * - owners and admins change roles and disable or enable, except: only owners touch owners or
 *   grant the owner role, and nobody changes their own membership.
 * The last-owner rule is not a permission; OwnerGuard enforces it for everyone.
 */
final class MembershipPolicy
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function viewAny(Authenticatable $user): bool
    {
        $actor = $this->actorRole();

        return $actor !== null && $actor !== CompanyRole::External;
    }

    public function changeRole(Authenticatable $user, Membership $target, CompanyRole $to): bool
    {
        $actor = $this->actorRole();

        return $actor !== null
            && $actor->manages()
            && ! $this->isSelf($user, $target)
            && $actor->mayHandle($target->role)
            && $actor->mayHandle($to);
    }

    public function disable(Authenticatable $user, Membership $target): bool
    {
        return $this->mayManage($user, $target);
    }

    public function enable(Authenticatable $user, Membership $target): bool
    {
        return $this->mayManage($user, $target);
    }

    private function mayManage(Authenticatable $user, Membership $target): bool
    {
        $actor = $this->actorRole();

        return $actor !== null && $actor->manages() && ! $this->isSelf($user, $target) && $actor->mayHandle($target->role);
    }

    private function isSelf(Authenticatable $user, Membership $target): bool
    {
        return $target->user_id === $user->getAuthIdentifier();
    }

    private function actorRole(): ?CompanyRole
    {
        $role = $this->current->role();

        return $role === null ? null : CompanyRole::tryFrom($role);
    }
}
