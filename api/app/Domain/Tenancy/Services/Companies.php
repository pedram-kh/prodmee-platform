<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Platform\Services\Files;
use App\Domain\Tenancy\Actions\CompanyLogo;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\Currency;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Queries\MyCompanies;
use App\Support\Tenancy\CompanyScope;

/**
 * Companies, as other domains may read them (STANDARDS §5.1). `companies` is a platform-level table
 * (no company_id), so listing ids is not a cross-tenant read; a caller that then works inside each
 * company names it explicitly with CurrentCompany::runAs (setter S3).
 */
final class Companies
{
    public function __construct(private readonly Files $files) {}

    /**
     * Every company id, oldest first.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        /** @var list<string> $ids */
        $ids = Company::query()->orderBy('created_at')->orderBy('id')->pluck('id')->all();

        return $ids;
    }

    /**
     * Company names by id (a platform table: no company scope involved).
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        /** @var array<string, string> $names */
        $names = Company::query()->whereIn('id', array_values(array_unique($ids)))->pluck('name', 'id')->all();

        return $names;
    }

    /**
     * A company's name and logo for a public page (P2-04, X6b): read by id from the platform table,
     * the logo signed by key convention (no file row read).
     *
     * @return array{name: string, logo: array{sm: string, lg: string}|null}|null
     */
    public function branding(string $id): ?array
    {
        $company = Company::query()->whereKey($id)->first(['id', 'name', 'logo_file_id']);

        return $company === null ? null : [
            'name' => $company->name,
            'logo' => CompanyLogo::urlsOf($this->files, $company->id, $company->logo_file_id)?->toArray(),
        ];
    }

    /** @return list<string> the currencies a company may use (P2-05: a budget plan's) */
    public function currencies(): array
    {
        return Currency::values();
    }

    /** A currency's minor-unit digits (P2-05, DB-3; CLP 0, the others 2); 2 for a code not supported. */
    public function currencyExponent(?string $currency): int
    {
        return (Currency::tryFrom((string) $currency) ?? Currency::EUR)->exponent();
    }

    /** A company's own storage quota in bytes (P2-05, D-B6), or null for the platform default. A platform table, read by id. */
    public function storageQuotaBytes(string $companyId): ?int
    {
        $quota = Company::query()->whereKey($companyId)->value('storage_quota_bytes');

        return is_numeric($quota) ? (int) $quota : null;
    }

    /** The current company's default currency (P2-05: a budget plan's currency until one is chosen). Scoped, never another company's. */
    public function currentDefaultCurrency(): string
    {
        $currency = CompanySettings::query()->value('default_currency');

        return is_string($currency) ? $currency : 'EUR';
    }

    /**
     * CH-010 P8: whether the current company allows calendar subscribe links (on by default). Read
     * inside the current company (the company scope applies; inside S9, the feed's company).
     */
    public function calendarFeedsAllowed(): bool
    {
        $allowed = CompanySettings::query()->value('calendar_feeds_allowed');

        return $allowed === null ? true : (bool) $allowed;
    }

    /** Whether a company is active (a platform table; P2-04 X6a: a suspended company's links stop). */
    public function isActive(string $id): bool
    {
        return Company::query()->whereKey($id)->where('status', CompanyStatus::Active)->exists();
    }

    /**
     * The current company's Sícala settings (P1-06, D9, D10): null means the platform default. Read
     * inside the current company (the company scope applies).
     *
     * @return array{model: string|null, capMicros: int|null}
     */
    public function aiSettings(): array
    {
        $settings = CompanySettings::query()->first();

        return ['model' => $settings?->ai_model, 'capMicros' => $settings?->ai_monthly_cap_micros];
    }

    /**
     * The person's active companies with their role (allowlist row X10, the switcher's query), for
     * Sícala's context block (P1-06, C6).
     *
     * @return list<array{id: string, name: string, role: string}>
     */
    public function membershipsOf(string $userId): array
    {
        return array_map(
            fn (array $c): array => ['id' => $c['id'], 'name' => $c['name'], 'role' => $c['role']],
            app(MyCompanies::class)->for($userId),
        );
    }

    /**
     * An active membership of the current company, by its id (P2-02: who may be put on a project),
     * or null for an unknown, disabled or other company's membership.
     *
     * @return array{userId: string, role: string}|null
     */
    public function activeMember(string $membershipId): ?array
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $membershipId)) {
            return null;
        }
        $m = Membership::query()->whereKey($membershipId)->where('status', 'active')->first();

        return $m === null ? null : ['userId' => $m->user_id, 'role' => $m->role->value];
    }

    /**
     * Roles of the given people's active memberships of the current company (P2-02: who on a
     * project is external; people who left or are disabled are absent).
     *
     * @param  list<string>  $userIds
     * @return array<string, string> user id => role
     */
    public function activeRoles(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $roles = [];
        foreach (Membership::query()->whereIn('user_id', $userIds)->where('status', 'active')->get(['user_id', 'role']) as $m) {
            $roles[$m->user_id] = $m->role->value;
        }

        return $roles;
    }

    /** The current company's longest-standing active owner (P4 run 2, P8: a deal's project's person). */
    public function firstActiveOwner(): ?string
    {
        $id = Membership::query()->where('role', 'owner')->where('status', 'active')->orderBy('created_at')->orderBy('id')->value('user_id');

        return is_string($id) ? $id : null;
    }

    /**
     * Active roles of people in **another** company (P2-02 half 2, tenancy.md X5b, X5c): the owner's
     * people on a shared project, seen by the partner, and the partner's people, seen by the owner.
     * Only `company_user` (user id, role) of active memberships; no other column.
     *
     * @param  list<string>  $userIds
     * @return array<string, string> user id => role
     */
    public function activeRolesIn(string $companyId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $roles = [];
        foreach (Membership::query()->withoutGlobalScope(CompanyScope::class)->where('company_id', $companyId)
            ->whereIn('user_id', $userIds)->where('status', 'active')->get(['user_id', 'role']) as $m) {
            $roles[$m->user_id] = $m->role->value;
        }

        return $roles;
    }

    /**
     * The active owners and admins of **another** company (P2-02 half 2, tenancy.md X5e): who is told
     * about a partnership on the other side.
     *
     * @return list<string> user ids
     */
    public function managerIdsOf(string $companyId): array
    {
        /** @var list<string> $ids */
        $ids = Membership::query()->withoutGlobalScope(CompanyScope::class)->where('company_id', $companyId)
            ->whereIn('role', ['owner', 'admin'])->where('status', 'active')
            ->orderBy('created_at')->pluck('user_id')->all();

        return $ids;
    }

    /**
     * The current company's active owners, admins and members, oldest first (P3: who may sit on the
     * greenlight committee or be named an approver; externals never).
     *
     * @return list<string> user ids
     */
    public function activeInternalIds(): array
    {
        /** @var list<string> $ids */
        $ids = Membership::query()
            ->whereIn('role', ['owner', 'admin', 'member'])
            ->where('status', 'active')
            ->orderBy('created_at')
            ->pluck('user_id')->all();

        return $ids;
    }

    /**
     * The current company's active owners and admins (P1-06: who is warned about Sícala usage).
     *
     * @return list<string> user ids
     */
    public function managerIds(): array
    {
        /** @var list<string> $ids */
        $ids = Membership::query()
            ->whereIn('role', ['owner', 'admin'])
            ->where('status', 'active')
            ->orderBy('created_at')
            ->pluck('user_id')->all();

        return $ids;
    }
}
