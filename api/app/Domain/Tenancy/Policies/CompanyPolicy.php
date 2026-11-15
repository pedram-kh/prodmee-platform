<?php

namespace App\Domain\Tenancy\Policies;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Company;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The current company itself (P7 = A): every member sees it; owners and admins edit it.
 * The actor's role comes from the membership SetCurrentCompany checked for this request.
 */
final class CompanyPolicy
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function view(Authenticatable $user, Company $company): bool
    {
        return $this->actorRoleIn($company) !== null;
    }

    public function update(Authenticatable $user, Company $company): bool
    {
        return $this->actorRoleIn($company)?->manages() === true;
    }

    /** Company activity (P1-05, D4, P13 = A): owners and admins. */
    public function viewActivity(Authenticatable $user, Company $company): bool
    {
        return $this->actorRoleIn($company)?->manages() === true;
    }

    private function actorRoleIn(Company $company): ?CompanyRole
    {
        $role = $this->current->role();

        return $this->current->id() === $company->id && $role !== null ? CompanyRole::tryFrom($role) : null;
    }
}
