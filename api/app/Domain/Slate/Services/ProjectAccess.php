<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Which of the current company's projects a person sees (P2-01, D3; P2-02, D2–D5). The one rule:
 * every route, every Sícala tool and the context resolve projects through visible().
 *
 * - Owners and admins see every project of the company.
 * - Members and externals see the projects they are on (a `project_members` row for them).
 * - An external sees a project read-only, without notes, budget, origin or comments (audience()).
 *
 * The role and the person come from the verified membership (CurrentCompany, set by the `company`
 * middleware or by a stream re-entering it), never from the request. A person's rows give nothing
 * while they cannot enter the company (left, disabled): the company door refuses them (C6).
 */
final class ProjectAccess
{
    public const INTERNAL = 'internal';

    public const EXTERNAL = 'external';

    private const INTERNAL_ROLES = ['owner', 'admin', 'member'];

    private const MANAGERS = ['owner', 'admin'];

    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * Limit a project query to what the current person may see (archived projects included only
     * if the query asks for them).
     *
     * @template TBuilder of Builder<Project>
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public function visible(Builder $query): Builder
    {
        if ($this->manages()) {
            return $query;
        }
        $userId = $this->current->userId();
        if ($userId === null || ! in_array($this->current->role(), ['member', 'external'], true)) {
            $query->whereRaw('false');

            return $query;
        }
        $query->whereExists(fn (QueryBuilder $on) => $on->from('project_members')
            ->whereColumn('project_members.company_id', 'projects.company_id')
            ->whereColumn('project_members.project_id', 'projects.id')
            ->where('project_members.user_id', $userId));

        return $query;
    }

    /** Whether the current person sees this project (the same rule as visible(), for one project). */
    public function sees(Project $project): bool
    {
        if ($project->company_id !== $this->current->id()) {
            return false;
        }
        if ($this->manages()) {
            return true;
        }
        $userId = $this->current->userId();

        return $userId !== null
            && in_array($this->current->role(), ['member', 'external'], true)
            && ProjectMember::query()->where('project_id', $project->id)->where('user_id', $userId)->exists();
    }

    /**
     * How the current person sees a project they can see: `internal` (owner, admin, a member on it)
     * or `external` (an external on it: read-only, no notes, budget, origin or comments; D5).
     * Half 2 adds the partner audiences.
     *
     * Fails closed (P2-02 review R1): only owner, admin and member are internal. Any other or
     * missing role gets the most restrictive audience.
     *
     * @return 'internal'|'external'
     */
    public function audience(): string
    {
        return in_array($this->current->role(), self::INTERNAL_ROLES, true) ? self::INTERNAL : self::EXTERNAL;
    }

    /** Owners, admins and members (not externals): create projects and read the company's formats and genres. */
    public function internal(): bool
    {
        return in_array($this->current->role(), self::INTERNAL_ROLES, true);
    }

    /** Owners and admins see every project, archive and restore, manage people, formats and genres, and delete anyone's comment. */
    public function manages(): bool
    {
        return in_array($this->current->role(), self::MANAGERS, true);
    }

    /** A project the person may see, by id (archived included), or null. */
    public function find(string $id): ?Project
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            return null;
        }

        return $this->visible(Project::query()->withTrashed())->whereKey($id)->first();
    }
}
