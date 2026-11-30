<?php

namespace App\Domain\Tenancy\Policies;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Groups (CH-008). G1: owners and admins create, rename and remove groups and put people in them.
 * P5 = A: owners and admins see every group; a member sees the groups they are in (the list is
 * narrowed by the controller); an external sees none.
 */
final class GroupPolicy
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function viewAny(Authenticatable $user): bool
    {
        $role = $this->role();

        return $role !== null && $role !== CompanyRole::External;
    }

    public function manage(Authenticatable $user): bool
    {
        return $this->role()?->manages() === true;
    }

    private function role(): ?CompanyRole
    {
        $role = $this->current->role();

        return $role === null ? null : CompanyRole::tryFrom($role);
    }
}
