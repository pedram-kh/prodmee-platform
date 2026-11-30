<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Tenancy\Actions\CreateCompany;
use App\Domain\Tenancy\Actions\SetCompanyStatus;
use App\Domain\Tenancy\Actions\SetStorageQuota;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The platform admin console's view of companies (P1-07, D2–D4; tenancy.md X7a–X7c, setter S6).
 *
 * **About, never into (D3).** The only company-owned table read here is `company_user`, and only
 * for member counts, owners and a user's memberships. Nothing here reads conversations, files,
 * profiles, invitations, keys, settings or company activity (`AdminArchTest`). `companies` and
 * `users` are platform tables.
 *
 * The callers (the Admin domain's controllers) have checked the platform-admin role and the second
 * factor.
 */
final class AdminCompanies
{
    public function __construct(
        private readonly Accounts $accounts,
        private readonly CreateCompany $create,
        private readonly SetCompanyStatus $status,
        private readonly SetStorageQuota $quota,
    ) {}

    /**
     * One page of companies, newest first, optionally searched by name or slug, with their member
     * counts and owners (X7a).
     *
     * @return array{items: list<array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>}>, nextCursor: string|null}
     */
    public function page(?string $search, ?string $cursor, int $limit): array
    {
        $page = Company::query()
            ->when($search !== null && $search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes((string) $search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'ilike', $like)->orWhere('slug', 'ilike', $like));
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($limit, ['*'], 'cursor', $cursor);
        /** @var list<Company> $companies */
        $companies = array_values($page->items());

        return ['items' => $this->describe($companies), 'nextCursor' => $page->nextCursor()?->encode()];
    }

    /** @return array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>}|null */
    public function find(string $id): ?array
    {
        $company = Company::query()->find($id);

        return $company instanceof Company ? $this->describe([$company])[0] : null;
    }

    /**
     * A user's memberships with each company's name and status, owned companies first (X7b), and
     * whether the user is that company's last active owner: the companies that block disabling the
     * account (walk F4). The same rule as lastOwnerOf (X7c), read without its lock: what the page
     * shows, not the decision, which lastOwnerOf makes under the lock.
     *
     * @return list<array{companyId: string, name: string, companyStatus: string, role: string, status: string, lastOwner: bool}>
     */
    public function membershipsOf(string $userId): array
    {
        $others = DB::table('company_user as other')
            ->whereColumn('other.company_id', 'company_user.company_id')
            ->whereColumn('other.user_id', '!=', 'company_user.user_id')
            ->where('other.role', 'owner')->where('other.status', 'active');
        $rows = DB::table('company_user')
            ->join('companies', 'companies.id', '=', 'company_user.company_id')
            ->where('company_user.user_id', $userId)
            ->orderByRaw("case when company_user.role = 'owner' then 0 else 1 end")
            ->orderBy('companies.name')
            ->select(['company_user.company_id', 'companies.name', 'companies.status as company_status', 'company_user.role', 'company_user.status'])
            ->selectSub($others->selectRaw('count(*)'), 'other_owners')
            ->get();

        return array_values(array_map(fn (object $r): array => [
            'companyId' => self::str($r, 'company_id'),
            'name' => self::str($r, 'name'),
            'companyStatus' => self::str($r, 'company_status'),
            'role' => self::str($r, 'role'),
            'status' => self::str($r, 'status'),
            'lastOwner' => self::str($r, 'role') === 'owner' && self::str($r, 'status') === 'active'
                && (int) (is_numeric($r->other_owners ?? null) ? $r->other_owners : 0) === 0,
        ], $rows->all()));
    }

    /**
     * The number of companies each user belongs to (for the users list).
     *
     * @param  list<string>  $userIds
     * @return array<string, int> user id => count
     */
    public function membershipCounts(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $counts = [];
        foreach (DB::table('company_user')->whereIn('user_id', $userIds)->groupBy('user_id')->get(['user_id', DB::raw('count(*) as n')]) as $r) {
            $counts[self::str($r, 'user_id')] = (int) (is_numeric($r->n ?? null) ? $r->n : 0);
        }

        return $counts;
    }

    /**
     * The companies this user is the last active owner of (X7c, TD-021). Locks each owned company's
     * row FOR UPDATE first, so it must be called inside the caller's transaction, and the answer
     * holds until that transaction ends (the P1-02 owner lock).
     *
     * @return list<array{id: string, name: string}>
     */
    public function lastOwnerOf(string $userId): array
    {
        $owned = DB::table('company_user')->where('user_id', $userId)->where('role', 'owner')->where('status', 'active')->pluck('company_id')->all();
        if ($owned === []) {
            return [];
        }
        $locked = DB::table('companies')->whereIn('id', $owned)->orderBy('id')->lockForUpdate()->get(['id', 'name']);
        $last = [];
        foreach ($locked as $company) {
            $others = DB::table('company_user')
                ->where('company_id', self::str($company, 'id'))
                ->where('user_id', '!=', $userId)
                ->where('role', 'owner')->where('status', 'active')
                ->count();
            if ($others === 0) {
                $last[] = ['id' => self::str($company, 'id'), 'name' => self::str($company, 'name')];
            }
        }

        return $last;
    }

    /** Creates a company with its first owner; a new owner gets an invited account (P11 = A). */
    public function create(string $name, string $ownerEmail, string $ownerName, string $locale, string $actorId): string
    {
        [$owner] = $this->accounts->findOrInvite($ownerEmail, $ownerName, $locale);

        return ($this->create)($name, $owner, $actorId)->id;
    }

    public function owner(string $email): ?AccountRef
    {
        return $this->accounts->find($email);
    }

    /** P2-05 (D-B6): a company's storage quota in gigabytes, or null for the platform default. */
    public function setStorageQuota(string $companyId, ?int $gigabytes, string $actorId): void
    {
        ($this->quota)($companyId, $gigabytes, $actorId);
    }

    /** @return array{quotaBytes: int|null, defaultBytes: int} a company's own quota (null: the default) */
    public function storage(string $companyId): array
    {
        $own = Company::query()->whereKey($companyId)->value('storage_quota_bytes');
        $default = config('prodmee.files.company_quota_bytes');
        assert(is_int($default));

        return ['quotaBytes' => is_numeric($own) ? (int) $own : null, 'defaultBytes' => $default];
    }

    /** Suspends (true) or reactivates (false) a company; false when it already was. */
    public function setSuspended(string $companyId, bool $suspended, string $actorId): bool
    {
        return ($this->status)($companyId, $suspended ? CompanyStatus::Suspended : CompanyStatus::Active, $actorId);
    }

    /**
     * Member counts and active owners for a page of companies (X7a).
     *
     * @param  list<Company>  $companies
     * @return list<array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>}>
     */
    private function describe(array $companies): array
    {
        $ids = array_map(fn (Company $c) => $c->id, $companies);
        $members = [];
        $owners = [];
        if ($ids !== []) {
            foreach (DB::table('company_user')->whereIn('company_id', $ids)->where('status', 'active')->groupBy('company_id')->get(['company_id', DB::raw('count(*) as n')]) as $r) {
                $members[self::str($r, 'company_id')] = (int) (is_numeric($r->n ?? null) ? $r->n : 0);
            }
            foreach (DB::table('company_user')->whereIn('company_id', $ids)->where('role', 'owner')->where('status', 'active')->get(['company_id', 'user_id']) as $r) {
                $owners[self::str($r, 'company_id')][] = self::str($r, 'user_id');
            }
        }
        $people = $this->accounts->summaries(array_merge([], ...array_values($owners)));

        return array_map(fn (Company $c): array => [
            'id' => $c->id,
            'name' => $c->name,
            'slug' => $c->slug,
            'status' => $c->status->value,
            'createdAt' => $c->created_at?->toIso8601String() ?? '',
            'members' => $members[$c->id] ?? 0,
            'owners' => array_values(array_filter(array_map(
                fn (string $uid): ?array => isset($people[$uid]) ? ['id' => $uid, 'name' => $people[$uid]->accountName, 'displayName' => $people[$uid]->name, 'email' => $people[$uid]->email] : null,
                $owners[$c->id] ?? [],
            ))),
        ], $companies);
    }

    private static function str(object $row, string $key): string
    {
        $value = $row->{$key} ?? '';

        return is_string($value) ? $value : '';
    }
}
