<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Project;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * The one definition of "on the project" (CH-008, G3, condition C4): a person is on a project of a
 * company when they have a `project_members` row on it, or when a **live** group of that company is
 * on it (`project_groups`) and they are in that group (`group_members`) with an **active** membership
 * of the company as owner, admin or member.
 *
 * - A removed (soft-deleted) group gives nothing (C1).
 * - A disabled membership, or one that became external, gives nothing through a group from that
 *   moment (C2): the membership is read here, not only cleaned up later.
 * - Both sides always in the same company: a group never reaches another company's project (P8).
 *
 * Nothing else reads `project_members` or `project_groups` to decide access: `ProjectAccess`,
 * `PartnerAccess` (the people filter, the people on projects) and Greenlight's recipients all come
 * here; an arch test fails if another file does (C4). The writes (adding and removing people and
 * groups) live in their actions.
 */
final class OnProject
{
    /** The roles a group can carry (G2): never an external, never a partner. */
    public const GROUP_ROLES = ['owner', 'admin', 'member'];

    /**
     * Limit a query on `projects` to the projects this person is on, in each project's own company.
     */
    public static function where(BuilderContract $query, string $userId): void
    {
        $query->where(fn (BuilderContract $q) => $q
            ->whereExists(fn (QueryBuilder $on) => self::direct($on, $userId))
            ->orWhereExists(fn (QueryBuilder $on) => self::throughGroup($on, $userId)));
    }

    /** Whether this person is on this project (the same rule, for one project). */
    public function is(Project $project, string $userId): bool
    {
        $query = DB::table('projects')->where('projects.id', $project->id)->where('projects.company_id', $project->company_id);
        self::where($query, $userId);

        return $query->exists();
    }

    /**
     * Everyone on these projects of one company, in the order they came on (directly, or the time
     * the later of their group joining the project and them joining the group). Each person once
     * per project (P7 = A): `direct` when they are on it themself, `via` the names of the live groups
     * that bring them, A–Z. Roles are not checked here for the direct rows (the caller keeps only
     * active memberships, as before); the group rows carry only owners, admins and members with an
     * active membership.
     *
     * `$companyId` is the projects' company: the current one, or the owner of a shared project
     * (X5b amended: a partner reads the owner's people on that project, groups included).
     *
     * @param  list<string>  $projectIds
     * @return array<string, list<array{userId: string, at: string, direct: bool, via: list<string>}>>
     */
    public function people(string $companyId, array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }
        /** @var array<string, array<string, array{userId: string, at: string, direct: bool, via: list<string>}>> $people */
        $people = [];
        $direct = DB::table('project_members')
            ->where('company_id', $companyId)->whereIn('project_id', $projectIds)
            ->orderBy('created_at')->orderBy('id')
            ->get(['project_id', 'user_id', 'created_at']);
        foreach ($direct as $r) {
            $projectId = self::text($r->project_id);
            $userId = self::text($r->user_id);
            $people[$projectId][$userId] = ['userId' => $userId, 'at' => self::text($r->created_at), 'direct' => true, 'via' => []];
        }
        $groups = DB::table('project_groups as pg')
            ->join('groups as g', fn (JoinClause $j) => $j->on('g.company_id', '=', 'pg.company_id')->on('g.id', '=', 'pg.group_id'))
            ->join('group_members as gm', fn (JoinClause $j) => $j->on('gm.company_id', '=', 'pg.company_id')->on('gm.group_id', '=', 'pg.group_id'))
            ->join('company_user as cu', fn (JoinClause $j) => $j->on('cu.company_id', '=', 'gm.company_id')->on('cu.user_id', '=', 'gm.user_id'))
            ->where('pg.company_id', $companyId)->whereIn('pg.project_id', $projectIds)
            ->whereNull('g.deleted_at')
            ->where('cu.status', 'active')->whereIn('cu.role', self::GROUP_ROLES)
            ->orderByRaw('greatest(pg.created_at, gm.created_at)')->orderBy('g.name')
            ->get(['pg.project_id', 'gm.user_id', 'g.name', DB::raw('greatest(pg.created_at, gm.created_at) as at')]);
        foreach ($groups as $r) {
            $projectId = self::text($r->project_id);
            $userId = self::text($r->user_id);
            $people[$projectId][$userId] ??= ['userId' => $userId, 'at' => self::text($r->at), 'direct' => false, 'via' => []];
            $people[$projectId][$userId]['via'][] = self::text($r->name);
        }

        $out = [];
        foreach ($people as $projectId => $list) {
            $rows = array_values($list);
            foreach ($rows as &$row) {
                $via = array_values(array_unique($row['via']));
                usort($via, 'strcasecmp');
                $row['via'] = $via;
            }
            unset($row);
            usort($rows, fn (array $a, array $b) => strcmp($a['at'], $b['at']) ?: strcmp($a['userId'], $b['userId']));
            $out[$projectId] = $rows;
        }

        return $out;
    }

    /**
     * The ids of everyone on one project of the current company, in the order they came on
     * (Greenlight's recipients).
     *
     * @return list<string>
     */
    public function userIds(string $companyId, string $projectId): array
    {
        return array_column($this->people($companyId, [$projectId])[$projectId] ?? [], 'userId');
    }

    /**
     * The live groups on one project, A–Z, each with how many people it brings (active owners,
     * admins and members: the same rule as access). For the People tab (CH-008).
     *
     * @return list<array{id: string, name: string, count: int}>
     */
    public function groupsOn(string $companyId, string $projectId): array
    {
        $rows = DB::table('project_groups as pg')
            ->join('groups as g', fn (JoinClause $j) => $j->on('g.company_id', '=', 'pg.company_id')->on('g.id', '=', 'pg.group_id'))
            ->where('pg.company_id', $companyId)->where('pg.project_id', $projectId)
            ->whereNull('g.deleted_at')
            ->select(['g.id', 'g.name'])
            ->selectSub(fn (QueryBuilder $q) => $q->from('group_members as gm')
                ->join('company_user as cu', fn (JoinClause $j) => $j->on('cu.company_id', '=', 'gm.company_id')->on('cu.user_id', '=', 'gm.user_id'))
                ->whereColumn('gm.company_id', 'pg.company_id')->whereColumn('gm.group_id', 'pg.group_id')
                ->where('cu.status', 'active')->whereIn('cu.role', self::GROUP_ROLES)
                ->selectRaw('count(*)'), 'people')
            ->orderByRaw('lower(g.name)')->orderBy('g.id')
            ->get();

        return array_values(array_map(fn (object $r): array => [
            'id' => self::text($r->id ?? null),
            'name' => self::text($r->name ?? null),
            'count' => (int) (is_numeric($r->people ?? null) ? $r->people : 0),
        ], $rows->all()));
    }

    /** How many live projects of the company this group is on (a person joining it is told, P3 = A). */
    public function projectCount(string $companyId, string $groupId): int
    {
        return DB::table('project_groups as pg')
            ->join('projects as p', fn (JoinClause $j) => $j->on('p.company_id', '=', 'pg.company_id')->on('p.id', '=', 'pg.project_id'))
            ->where('pg.company_id', $companyId)->where('pg.group_id', $groupId)
            ->whereNull('p.deleted_at')
            ->count();
    }

    /**
     * Projects a live group of the current company is on: the board's and list's Group filter
     * (G4). Adds the condition to a query on `projects`.
     */
    public static function whereGroup(BuilderContract $query, string $groupId): void
    {
        $query->whereExists(fn (QueryBuilder $on) => $on->from('project_groups as pg')
            ->join('groups as g', fn (JoinClause $j) => $j->on('g.company_id', '=', 'pg.company_id')->on('g.id', '=', 'pg.group_id'))
            ->whereColumn('pg.company_id', 'projects.company_id')
            ->whereColumn('pg.project_id', 'projects.id')
            ->where('pg.group_id', $groupId)
            ->whereNull('g.deleted_at'));
    }

    private static function direct(QueryBuilder $on, string $userId): void
    {
        $on->from('project_members')
            ->whereColumn('project_members.company_id', 'projects.company_id')
            ->whereColumn('project_members.project_id', 'projects.id')
            ->where('project_members.user_id', $userId);
    }

    private static function throughGroup(QueryBuilder $on, string $userId): void
    {
        $on->from('group_members as gm')
            ->join('project_groups as pg', fn (JoinClause $j) => $j->on('pg.company_id', '=', 'gm.company_id')->on('pg.group_id', '=', 'gm.group_id'))
            ->join('groups as g', fn (JoinClause $j) => $j->on('g.company_id', '=', 'gm.company_id')->on('g.id', '=', 'gm.group_id'))
            ->join('company_user as cu', fn (JoinClause $j) => $j->on('cu.company_id', '=', 'gm.company_id')->on('cu.user_id', '=', 'gm.user_id'))
            ->whereColumn('gm.company_id', 'projects.company_id')
            ->whereColumn('pg.project_id', 'projects.id')
            ->where('gm.user_id', $userId)
            ->whereNull('g.deleted_at')
            ->where('cu.status', 'active')
            ->whereIn('cu.role', self::GROUP_ROLES);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
