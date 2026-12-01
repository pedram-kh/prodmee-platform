<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Slate\Services\OnProject;
use App\Domain\Tenancy\Actions\ManageGroups;
use App\Domain\Tenancy\Models\Group;
use App\Domain\Tenancy\Models\GroupMember;
use App\Domain\Tenancy\Models\Membership;

/**
 * What other domains may read about the current company's groups (CH-008; STANDARDS §5.1). Live
 * groups only: a removed one is never listed (P1 = A, C1). A group's people are its owners, admins
 * and members with an active membership; a disabled person or an external is not listed (C2), the
 * same rule OnProject applies for access.
 */
final class Groups
{
    public function __construct(private readonly Accounts $accounts, private readonly OnProject $onProject) {}

    /**
     * A live group of the current company, or null.
     *
     * @return array{id: string, name: string}|null
     */
    public function live(string $id): ?array
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            return null;
        }
        $group = Group::query()->whereKey($id)->first();

        return $group === null ? null : ['id' => $group->id, 'name' => $group->name];
    }

    /**
     * The company's live groups, A–Z, each with its people (shown name, membership id, role), A–Z,
     * and how many live projects it is on (P1 = A: the confirm before removing names it).
     * `$onlyFor`: a member sees only the groups they are in (P5 = A).
     *
     * @return list<array{id: string, name: string, projects: int, people: list<array{userId: string, membershipId: string, name: string, role: string}>}>
     */
    public function list(?string $onlyFor = null): array
    {
        $query = Group::query()->orderByRaw('lower(name)')->orderBy('id');
        if ($onlyFor !== null) {
            $query->whereIn('id', $this->idsOf($onlyFor));
        }
        $groups = $query->get(['id', 'company_id', 'name']);
        if ($groups->isEmpty()) {
            return [];
        }
        $rows = GroupMember::query()->whereIn('group_id', $groups->pluck('id')->all())->get(['group_id', 'user_id']);
        $memberships = Membership::query()->whereIn('user_id', $rows->pluck('user_id')->unique()->values()->all())
            ->where('status', 'active')->whereIn('role', ManageGroups::ROLES)
            ->get(['id', 'user_id', 'role'])->keyBy('user_id');
        $names = $this->accounts->summaries(array_values($memberships->keys()->all()));

        $people = [];
        foreach ($rows as $r) {
            $m = $memberships->get($r->user_id);
            $name = $names[$r->user_id]->name ?? null;
            if ($m instanceof Membership && is_string($name)) {
                $people[$r->group_id][] = ['userId' => $r->user_id, 'membershipId' => $m->id, 'name' => $name, 'role' => $m->role->value];
            }
        }
        $out = [];
        foreach ($groups as $g) {
            $list = $people[$g->id] ?? [];
            usort($list, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']) ?: strcmp($a['userId'], $b['userId']));
            $out[] = ['id' => $g->id, 'name' => $g->name, 'projects' => $this->onProject->projectCount($g->company_id, $g->id), 'people' => $list];
        }

        return $out;
    }

    /**
     * The people of a live group (active owners, admins and members): the tasks filter by group
     * (CH-010 T3a).
     *
     * @return list<string>
     */
    public function memberIds(string $groupId): array
    {
        $group = $this->live($groupId);
        if ($group === null) {
            return [];
        }
        $ids = GroupMember::query()->where('group_id', $groupId)->pluck('user_id')->all();
        /** @var list<string> $active */
        $active = Membership::query()->whereIn('user_id', $ids)->where('status', 'active')->whereIn('role', ManageGroups::ROLES)->pluck('user_id')->all();

        return $active;
    }

    /**
     * The live groups this person is in (the board's Group filter for a member, P6 = A).
     *
     * @return list<string>
     */
    public function idsOf(string $userId): array
    {
        /** @var list<string> $ids */
        $ids = GroupMember::query()->where('user_id', $userId)
            ->whereIn('group_id', Group::query()->select('id'))
            ->pluck('group_id')->all();

        return $ids;
    }
}
