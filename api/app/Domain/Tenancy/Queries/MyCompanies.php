<?php

namespace App\Domain\Tenancy\Queries;

use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CompanyScope;

/**
 * Allowlist row X10 (tenancy.md): the companies a user may switch to, read across companies
 * before one is chosen. Only the user's own active memberships in active companies; only id, name
 * and role leave this class.
 */
final class MyCompanies
{
    /**
     * @return list<array{id: string, name: string, role: string}>
     */
    public function for(string $userId): array
    {
        $memberships = Membership::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('user_id', $userId)
            ->where('status', MembershipStatus::Active)
            ->whereRelation('company', 'status', CompanyStatus::Active)
            ->with('company:id,name')
            ->get();

        $companies = [];
        foreach ($memberships as $membership) {
            if ($membership->company !== null) {
                $companies[] = ['id' => $membership->company->id, 'name' => $membership->company->name, 'role' => $membership->role->value];
            }
        }
        usort($companies, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']) ?: strcmp($a['id'], $b['id']));

        return $companies;
    }
}
