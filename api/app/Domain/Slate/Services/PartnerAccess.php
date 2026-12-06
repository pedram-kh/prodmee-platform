<?php

namespace App\Domain\Slate\Services;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\PartnerProjectMember;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CompanyScope;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\PartnerGrant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;

/**
 * The co-production door (P2-02 half 2, tenancy.md X5a–X5d): the **only** reads of another
 * company's rows for co-productions. Everything starts from an **active** grant of the current
 * (partner) company, of an **active** owner company (C8); a partner's owners and admins see every
 * project granted to it, its members only those they are on (D9), its externals none (P16 = B).
 * Then only that project's row and its children, by the granted project id.
 *
 * It also gives the owner its partners' people on its own projects (X5c), and the partner its
 * pending invitations (X5d, the C9 fields only), and its own log the titles of its shared projects
 * (X5f, walk G2).
 */
final class PartnerAccess
{
    private const PARTNER_MANAGERS = ['owner', 'admin'];

    /** @var array<string, PartnerGrant>|null this request's grants, by project id */
    private ?array $grants = null;

    private ?string $grantsFor = null;

    public function __construct(private readonly CurrentCompany $current, private readonly Companies $companies, private readonly Files $files, private readonly OnProject $onProject) {}

    /**
     * The current person's active grants, by project id (X5a). Empty inside setter S7, with no
     * company, or for a role that has none (an external of the partner).
     *
     * @return array<string, PartnerGrant>
     */
    public function grants(): array
    {
        $key = $this->current->id().'|'.$this->current->userId().'|'.$this->current->role();
        if ($this->grants !== null && $this->grantsFor === $key) {
            return $this->grants;
        }
        $grants = [];
        foreach ($this->activeGrants()->get() as $row) {
            $grants[$row->project_id] = self::grantOf($row);
        }
        $this->grantsFor = $key;

        return $this->grants = $grants;
    }

    /** The active grant for one project, or null (X5a). */
    public function grantFor(string $projectId): ?PartnerGrant
    {
        return $this->grants()[strtolower($projectId)] ?? null;
    }

    /**
     * C2: the grant read again inside the write's transaction, `FOR SHARE`, with the same rules
     * (active, owner active, the person still on it). Null when it is gone.
     */
    public function lockActiveGrant(PartnerGrant $grant): ?PartnerGrant
    {
        $row = $this->activeGrants()->where('project_companies.id', $grant->grantId)->sharedLock()->first();

        return $row === null ? null : self::grantOf($row);
    }

    /** A project shared with the current person, by id (archived included), carrying its grant; or null. */
    public function find(string $id): ?Project
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $id) || ($grant = $this->grantFor($id)) === null) {
            return null;
        }
        $project = Project::query()->withoutGlobalScope(CompanyScope::class)->withTrashed()
            ->where('company_id', $grant->ownerCompanyId)->whereKey($grant->projectId)->first();
        if ($project !== null) {
            $project->partnerGrant = $grant;
        }

        return $project;
    }

    /**
     * The board and the list (P14 = A): the current company's projects the person may see, and the
     * projects shared with them, in one query. Format and genre names and the checklist count are
     * read with each row's own company (X5b).
     *
     * @return Builder<Project>
     */
    public function boardQuery(ProjectAccess $access): Builder
    {
        $companyId = $this->current->require();
        $shared = array_keys($this->grants());

        return Project::query()->withoutGlobalScope(CompanyScope::class)
            ->where(function (Builder $q) use ($access, $companyId, $shared): void {
                $q->where(fn (Builder $own) => $access->visible($own->where('projects.company_id', $companyId)));
                if ($shared !== []) {
                    $q->orWhereIn('projects.id', $shared);
                }
            })
            ->with([
                'formatOption' => fn ($q) => $q->withoutGlobalScope(CompanyScope::class),
                'genreOption' => fn ($q) => $q->withoutGlobalScope(CompanyScope::class),
            ])
            ->withCount(['checklistItems as checklist_done' => fn (Builder $q) => $q->withoutGlobalScope(CompanyScope::class)->where('done', true)]);
    }

    /**
     * The people filter for one person (D12, AND across people): on the project in its own company,
     * or the partner's own person on an active partnership of it (X5c for the owner; the partner's
     * own rows for the partner).
     *
     * @param  Builder<Project>  $query
     */
    public function whereOnProject(Builder $query, string $userId): void
    {
        // On the project in its own company (OnProject: directly or through a live group, CH-008), or
        // the partner's own person on an active partnership of it.
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $own) => OnProject::where($own, $userId))
            ->orWhereExists(fn (QueryBuilder $on) => $on->from('partner_project_members')
                ->join('project_companies', 'project_companies.id', '=', 'partner_project_members.partnership_id')
                ->whereColumn('project_companies.project_id', 'projects.id')
                ->whereColumn('project_companies.company_id', 'projects.company_id')
                ->where('project_companies.status', 'active')
                ->where('partner_project_members.user_id', $userId)));
    }

    /**
     * Which of the current company's own projects have an active partner (the "Coprod" mark).
     *
     * @param  list<string>  $projectIds
     * @return array<string, true>
     */
    public function coproduced(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }
        $marked = [];
        foreach (ProjectCompany::query()->whereIn('project_id', $projectIds)->where('status', 'active')->pluck('project_id') as $id) {
            if (is_string($id)) {
                $marked[$id] = true;
            }
        }

        return $marked;
    }

    /**
     * CH-011 X9: the active partner companies of the current company's own projects, by project id,
     * with their names (the card's partner icon). Only rows of the company's own grants are read.
     *
     * @param  list<string>  $projectIds
     * @return array<string, list<array{id: string, name: string}>>
     */
    public function partnersOf(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }
        $rows = ProjectCompany::query()->whereIn('project_id', $projectIds)->where('status', 'active')
            ->orderBy('created_at')->get(['project_id', 'partner_company_id']);
        $names = $this->companies->names(array_values(array_filter($rows->pluck('partner_company_id')->all(), 'is_string')));
        $out = [];
        foreach ($rows as $row) {
            $out[$row->project_id][] = ['id' => $row->partner_company_id, 'name' => $names[$row->partner_company_id] ?? ''];
        }

        return $out;
    }

    /**
     * Put the grant on each shared project of a page (rows of the board query).
     *
     * @param  iterable<Project>  $projects
     */
    public function attach(iterable $projects): void
    {
        $grants = $this->grants();
        foreach ($projects as $project) {
            if ($project->company_id !== $this->current->id() && isset($grants[$project->id])) {
                $project->partnerGrant = $grants[$project->id];
            }
        }
    }

    /**
     * A project's child rows (X5b): the current company's own as usual; for a shared project, the
     * owner's rows of that project only.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return Builder<TModel>
     */
    public function rows(Project $project, string $model): Builder
    {
        $grant = $project->partnerGrant;
        if ($grant === null) {
            return $model::query()->where('project_id', $project->id);
        }
        $table = (new $model)->getTable();

        return $model::query()->withoutGlobalScope(CompanyScope::class)
            ->where($table.'.company_id', $grant->ownerCompanyId)->where($table.'.project_id', $grant->projectId);
    }

    /**
     * A shared project's files (P2-03, X5b): the owner company's rows of these ids, through Platform's
     * Files::documentsIn, pinned to the grant's owner company. The caller read the project's links
     * first (rows()), so the ids are the shared project's.
     *
     * @param  list<string>  $fileIds
     * @return array<string, DocumentFacts>
     */
    public function documentFiles(Project $project, string $collection, array $fileIds): array
    {
        $grant = $project->partnerGrant;
        if ($grant === null) {
            return [];
        }

        return $this->files->documentsIn($grant->ownerCompanyId, $collection, $fileIds);
    }

    /** A shared project's own format and genre options (their names; X5b). */
    public function loadOptions(Project $project): void
    {
        $grant = $project->partnerGrant;
        if ($grant === null) {
            $project->loadMissing(['formatOption', 'genreOption']);

            return;
        }
        $project->setRelation('formatOption', $project->format_option_id === null ? null
            : CompanyProjectFormat::query()->withoutGlobalScope(CompanyScope::class)->where('company_id', $grant->ownerCompanyId)->find($project->format_option_id));
        $project->setRelation('genreOption', $project->genre_option_id === null ? null
            : CompanyProjectGenre::query()->withoutGlobalScope(CompanyScope::class)->where('company_id', $grant->ownerCompanyId)->find($project->genre_option_id));
    }

    /**
     * Everyone on these projects, both companies (P12 = A), in the order they were added:
     * [projectId => list of [userId, role]] for people with an active membership of their own
     * company. Own projects: the company's people and its active partners' people (X5c). Shared
     * projects: the owner's people (X5b, groups included since CH-008) and the partner's own people on
     * that partnership. The company's own people come from OnProject: `direct` when on the project
     * themself, `via` the live groups that bring them (CH-008, P7 = A: each person once).
     *
     * @param  list<Project>  $projects
     * @return array<string, list<array{userId: string, role: string, companyId: string, direct: bool, via: list<string>}>>
     */
    public function people(array $projects): array
    {
        $own = [];
        $shared = [];
        foreach ($projects as $p) {
            if ($p->partnerGrant === null) {
                $own[] = $p->id;
            } else {
                $shared[] = $p;
            }
        }
        /** @var list<array{projectId: string, userId: string, companyId: string, at: string, direct: bool, via: list<string>}> $rows */
        $rows = [];
        if ($own !== []) {
            $companyId = $this->current->require();
            foreach ($this->onProject->people($companyId, $own) as $projectId => $list) {
                foreach ($list as $r) {
                    $rows[] = ['projectId' => $projectId, 'userId' => $r['userId'], 'companyId' => $companyId, 'at' => $r['at'], 'direct' => $r['direct'], 'via' => $r['via']];
                }
            }
            foreach (PartnerProjectMember::query()->withoutGlobalScope(CompanyScope::class)
                ->join('project_companies', 'project_companies.id', '=', 'partner_project_members.partnership_id')
                ->where('project_companies.company_id', $this->current->require())
                ->whereIn('project_companies.project_id', $own)->where('project_companies.status', 'active')
                ->get(['project_companies.project_id', 'partner_project_members.user_id', 'partner_project_members.company_id', 'partner_project_members.created_at']) as $r) {
                $rows[] = ['projectId' => self::text($r->getAttribute('project_id')), 'userId' => $r->user_id, 'companyId' => $r->company_id, 'at' => (string) $r->created_at, 'direct' => true, 'via' => []];
            }
        }
        foreach ($shared as $p) {
            $grant = $p->partnerGrant;
            assert($grant !== null);
            foreach ($this->onProject->people($grant->ownerCompanyId, [$grant->projectId])[$grant->projectId] ?? [] as $r) {
                $rows[] = ['projectId' => $p->id, 'userId' => $r['userId'], 'companyId' => $grant->ownerCompanyId, 'at' => $r['at'], 'direct' => $r['direct'], 'via' => $r['via']];
            }
            foreach (PartnerProjectMember::query()->where('partnership_id', $grant->grantId)->get(['user_id', 'company_id', 'created_at']) as $r) {
                $rows[] = ['projectId' => $p->id, 'userId' => $r->user_id, 'companyId' => $r->company_id, 'at' => (string) $r->created_at, 'direct' => true, 'via' => []];
            }
        }
        usort($rows, fn (array $a, array $b) => strcmp($a['at'], $b['at']));

        $byCompany = [];
        foreach ($rows as $r) {
            $byCompany[$r['companyId']][$r['userId']] = $r['userId'];
        }
        $roles = [];
        foreach ($byCompany as $companyId => $userIds) {
            $roles[$companyId] = $companyId === $this->current->id()
                ? $this->companies->activeRoles(array_values($userIds))
                : $this->companies->activeRolesIn($companyId, array_values($userIds));
        }

        $people = [];
        foreach ($rows as $r) {
            $role = $roles[$r['companyId']][$r['userId']] ?? null;
            if ($role !== null) {
                $people[$r['projectId']][$r['userId']] ??= ['userId' => $r['userId'], 'role' => $role, 'companyId' => $r['companyId'], 'direct' => $r['direct'], 'via' => $r['via']];
            }
        }

        return array_map(fn (array $list) => array_values($list), $people);
    }

    /**
     * The companies whose people see a project (walk G1), the owner first: for the owner company's
     * own project, itself and its active partners in the order they joined (X5c); for a shared
     * project, the owner and the current company only (a partner never learns of another partner).
     *
     * @return list<string>
     */
    public function companiesOf(Project $project): array
    {
        $grant = $project->partnerGrant;
        if ($grant !== null) {
            return [$grant->ownerCompanyId, $grant->partnerCompanyId];
        }
        /** @var list<string> $partners */
        $partners = ProjectCompany::query()->where('project_id', $project->id)->where('status', 'active')
            ->orderBy('decided_at')->orderBy('id')->pluck('partner_company_id')->all();

        return [$project->company_id, ...$partners];
    }

    /**
     * The current company's pending invitations (X5d): only what C9 allows before acceptance.
     *
     * @return list<array{id: string, ownerCompanyId: string, projectTitle: string, invitedBy: string|null, access: string, invitedAt: string}>
     */
    public function pendingInvitations(): array
    {
        $rows = ProjectCompany::query()->withoutGlobalScope(CompanyScope::class)
            ->join('companies as owner', 'owner.id', '=', 'project_companies.company_id')
            ->join('projects', fn (JoinClause $j) => $j->on('projects.id', '=', 'project_companies.project_id')->on('projects.company_id', '=', 'project_companies.company_id'))
            ->where('project_companies.partner_company_id', $this->current->require())
            ->where('project_companies.status', 'invited')->where('owner.status', 'active')
            ->orderByDesc('project_companies.created_at')->orderByDesc('project_companies.id')
            ->get(['project_companies.id', 'project_companies.company_id', 'projects.title', 'project_companies.invited_by', 'project_companies.access', 'project_companies.created_at']);

        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'id' => $r->id,
                'ownerCompanyId' => $r->company_id,
                'projectTitle' => self::text($r->getAttribute('title')),
                'invitedBy' => $r->invited_by,
                'access' => $r->access,
                'invitedAt' => $r->created_at->toIso8601ZuluString(),
            ];
        }

        return $list;
    }

    /**
     * One pending invitation of the current company, locked for the decision (X5d), or null.
     */
    public function pendingInvitation(string $id): ?ProjectCompany
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            return null;
        }

        return ProjectCompany::query()->withoutGlobalScope(CompanyScope::class)
            ->join('companies as owner', 'owner.id', '=', 'project_companies.company_id')
            ->where('project_companies.partner_company_id', $this->current->require())
            ->where('owner.status', 'active')
            ->whereKey($id)->lockForUpdate()->first(['project_companies.*']);
    }

    /** Whether the project behind a partnership is archived (X5d: accepting waits for a restore, C5). */
    public function projectArchived(ProjectCompany $partnership): bool
    {
        $deleted = Project::query()->withoutGlobalScope(CompanyScope::class)->withTrashed()
            ->where('company_id', $partnership->company_id)->whereKey($partnership->project_id)->value('deleted_at');

        return $deleted !== null;
    }

    /**
     * The current company's own partnership for a shared project, locked (leaving, C2), or null.
     */
    public function lockPartnership(PartnerGrant $grant): ?ProjectCompany
    {
        return ProjectCompany::query()->withoutGlobalScope(CompanyScope::class)
            ->where('partner_company_id', $this->current->require())->whereKey($grant->grantId)->lockForUpdate()->first();
    }

    /**
     * The partner's own activity log (P2-02 half 2 walk G2, X5f): the title of the project behind
     * each of the current company's partnerships, while the partnership is pending or active and
     * its owner company active. Any other partnership has no title (the log says "a project no
     * longer shared").
     *
     * @param  list<string>  $partnershipIds
     * @return array<string, string> partnership id => project title
     */
    public function sharedTitles(array $partnershipIds): array
    {
        $ids = array_values(array_filter($partnershipIds, fn (string $id) => preg_match('/^[0-9a-f-]{36}$/i', $id) === 1));
        if ($ids === []) {
            return [];
        }
        $rows = ProjectCompany::query()->withoutGlobalScope(CompanyScope::class)
            ->join('companies as owner', 'owner.id', '=', 'project_companies.company_id')
            ->join('projects', fn (JoinClause $j) => $j->on('projects.id', '=', 'project_companies.project_id')->on('projects.company_id', '=', 'project_companies.company_id'))
            ->where('project_companies.partner_company_id', $this->current->require())
            ->whereIn('project_companies.status', ['invited', 'active'])->where('owner.status', 'active')
            ->whereIn('project_companies.id', $ids)
            ->get(['project_companies.id', 'projects.title']);

        $titles = [];
        foreach ($rows as $r) {
            $titles[$r->id] = self::text($r->getAttribute('title'));
        }

        return $titles;
    }

    /** @return Builder<ProjectCompany> */
    private function activeGrants(): Builder
    {
        $companyId = $this->current->id();
        $userId = $this->current->userId();
        $role = $this->current->role();
        $query = ProjectCompany::query()->withoutGlobalScope(CompanyScope::class)
            ->join('companies as owner', 'owner.id', '=', 'project_companies.company_id')
            ->where('project_companies.status', 'active')->where('owner.status', 'active')
            ->select('project_companies.*');
        if ($companyId === null || $userId === null || $this->current->partnerGrant() !== null
            || ! in_array($role, ['owner', 'admin', 'member'], true)) {
            return $query->whereRaw('false');
        }
        $query->where('project_companies.partner_company_id', $companyId);
        if (! in_array($role, self::PARTNER_MANAGERS, true)) {
            $query->whereExists(fn (QueryBuilder $on) => $on->from('partner_project_members')
                ->where('partner_project_members.company_id', $companyId)
                ->whereColumn('partner_project_members.partnership_id', 'project_companies.id')
                ->where('partner_project_members.user_id', $userId));
        }

        return $query;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function grantOf(ProjectCompany $row): PartnerGrant
    {
        return new PartnerGrant($row->id, $row->company_id, $row->project_id, $row->partner_company_id, $row->access);
    }
}
