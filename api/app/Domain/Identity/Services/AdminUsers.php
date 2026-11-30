<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Actions\DisableUser;
use App\Domain\Identity\Actions\EnableUser;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountGuard\CannotDisableSelf;
use App\Domain\Identity\Services\AccountGuard\LastOwnerOfCompanies;
use App\Domain\Identity\Services\AccountGuard\LastPlatformAdmin;
use App\Domain\Tenancy\Services\AdminCompanies;
use Illuminate\Database\Eloquent\Builder;

/**
 * The platform admin console's view of accounts (P1-07, D4). Names, emails, statuses and which
 * companies an account belongs to; never a profile's private fields (D3). Disabling refuses your
 * own account, the last active platform admin, and the last active owner of any company (P10 = A,
 * TD-021).
 */
final class AdminUsers
{
    public function __construct(
        private readonly AdminCompanies $companies,
        private readonly DisableUser $disable,
        private readonly EnableUser $enable,
    ) {}

    /**
     * One page of accounts, newest first, optionally searched by name or email.
     *
     * @return array{items: list<array{id: string, name: string, displayName: string|null, email: string, status: string, platformAdmin: bool, companies: int, createdAt: string}>, nextCursor: string|null}
     */
    public function page(?string $search, ?string $cursor, int $limit): array
    {
        $page = User::query()
            ->when($search !== null && $search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes((string) $search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like));
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($limit, ['*'], 'cursor', $cursor);
        /** @var list<User> $users */
        $users = array_values($page->items());
        $counts = $this->companies->membershipCounts(array_map(fn (User $u) => $u->id, $users));
        $displays = self::displayNames(array_map(fn (User $u) => $u->id, $users));

        return [
            'items' => array_map(fn (User $u): array => [...self::row($u, $displays[$u->id] ?? null), 'companies' => $counts[$u->id] ?? 0], $users),
            'nextCursor' => $page->nextCursor()?->encode(),
        ];
    }

    /** @return array{id: string, name: string, displayName: string|null, email: string, status: string, platformAdmin: bool, createdAt: string, memberships: list<array{companyId: string, name: string, companyStatus: string, role: string, status: string, lastOwner: bool}>}|null */
    public function find(string $id): ?array
    {
        $user = User::query()->find($id);
        if (! $user instanceof User) {
            return null;
        }

        return [...self::row($user, self::displayNames([$user->id])[$user->id] ?? null), 'memberships' => $this->companies->membershipsOf($user->id)];
    }

    /** @throws CannotDisableSelf|LastPlatformAdmin|LastOwnerOfCompanies */
    public function disable(string $id, string $actorId): bool
    {
        $user = User::query()->findOrFail($id);
        if ($user->id === $actorId) {
            throw new CannotDisableSelf;
        }
        if ($user->isDisabled()) {
            return false;
        }
        if ($user->platform_role === PlatformRole::Admin && PlatformAdmins::activeCount() <= 1) {
            throw new LastPlatformAdmin;
        }
        ($this->disable)($user, $actorId);

        return true;
    }

    public function enable(string $id, string $actorId): bool
    {
        return ($this->enable)(User::query()->findOrFail($id), $actorId);
    }

    /**
     * The profiles' display names by user id (CH-007 F5: the console shows the account name and,
     * when set, the display name the person is shown by elsewhere).
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private static function displayNames(array $ids): array
    {
        /** @var array<string, string> $names */
        $names = Profile::query()->whereIn('user_id', $ids)->pluck('display_name', 'user_id')->all();

        return array_filter($names, fn (string $n): bool => trim($n) !== '');
    }

    /** @return array{id: string, name: string, displayName: string|null, email: string, status: string, platformAdmin: bool, createdAt: string} */
    private static function row(User $u, ?string $displayName): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'displayName' => $displayName,
            'email' => $u->email,
            'status' => $u->status->value,
            'platformAdmin' => $u->platform_role === PlatformRole::Admin,
            'createdAt' => $u->created_at?->toIso8601String() ?? '',
        ];
    }
}
