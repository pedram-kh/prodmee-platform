<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Project;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which of the current company's projects a person sees (P2-01, D3). The one rule: every route,
 * every Sícala tool and the context resolve projects through visible(). Today owners, admins and
 * members see every project of the company and externals see none; P2-02 narrows this method to
 * per-project access without changing its callers.
 *
 * The role comes from the verified membership (CurrentCompany, set by the `company` middleware or
 * by a stream re-entering it), never from the request.
 */
final class ProjectAccess
{
    private const INTERNAL = ['owner', 'admin', 'member'];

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
        if (! $this->seesProjects()) {
            $query->whereRaw('false');
        }

        return $query;
    }

    /** Owners, admins and members (not externals) see and work on the company's projects. */
    public function seesProjects(): bool
    {
        return in_array($this->current->role(), self::INTERNAL, true);
    }

    /** Owners and admins archive and restore projects, manage the company's formats and genres, and delete anyone's comment. */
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
