<?php

namespace App\Domain\Tenancy\Queries;

use App\Domain\Platform\Services\Files;
use App\Domain\Tenancy\Actions\CompanyLogo;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CompanyScope;

/**
 * Allowlist row X10 (tenancy.md): the companies a user may switch to, read across companies
 * before one is chosen. Only the user's own active memberships in active companies; only id, name,
 * role and the logo's image URLs leave this class. The logo URLs are signed from the key
 * convention (P1-04): no company_files row is read across companies.
 */
final class MyCompanies
{
    public function __construct(private readonly Files $files) {}

    /**
     * @return list<array{id: string, name: string, role: string, logo: array{sm: string, lg: string}|null}>
     */
    public function for(string $userId): array
    {
        $memberships = Membership::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('user_id', $userId)
            ->where('status', MembershipStatus::Active)
            ->whereRelation('company', 'status', CompanyStatus::Active)
            ->with('company:id,name,logo_file_id')
            ->get();

        $companies = [];
        foreach ($memberships as $membership) {
            if ($membership->company !== null) {
                $company = $membership->company;
                $companies[] = [
                    'id' => $company->id,
                    'name' => $company->name,
                    'role' => $membership->role->value,
                    'logo' => CompanyLogo::urlsOf($this->files, $company->id, $company->logo_file_id)?->toArray(),
                ];
            }
        }
        usort($companies, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']) ?: strcmp($a['id'], $b['id']));

        return $companies;
    }
}
