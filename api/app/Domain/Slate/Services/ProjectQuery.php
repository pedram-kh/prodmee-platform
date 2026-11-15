<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Project;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The projects list and the board (P2-01, D6, P10, P14): only what ProjectAccess lets the person
 * see; archived projects only when asked; search in title, logline and tagline (each word, any
 * field, wildcards in the words taken literally); filters by stage, format, genre (a built-in code
 * or an option id), origin and budget, and people (P2-02 D12, TD-053: every person given is on the
 * project). An external's origin and budget filters are ignored: those fields are not theirs to see,
 * so they must not learn them by filtering (D5). Used by the route and by Sícala's search tool.
 */
final class ProjectQuery
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(private readonly ProjectAccess $access) {}

    /**
     * @param  array{q?: string|null, stage?: string|null, format?: string|null, genre?: string|null, origin?: string|null, budgetTier?: string|null, archived?: string|null, people?: list<string>}  $filters
     * @return CursorPaginator<int, Project>
     */
    public function page(array $filters, string $sort, ?string $cursor, int $limit): CursorPaginator
    {
        $query = $this->query($filters);
        match ($sort) {
            'title' => $query->orderBy('title')->orderBy('id'),
            '-createdAt' => $query->orderByDesc('created_at')->orderByDesc('id'),
            '-updatedAt' => $query->orderByDesc('updated_at')->orderByDesc('id'),
            default => $query->orderByDesc('stage_changed_at')->orderByDesc('id'),
        };

        return $query->cursorPaginate($limit, ['*'], 'cursor', $cursor);
    }

    /**
     * @param  array{q?: string|null, stage?: string|null, format?: string|null, genre?: string|null, origin?: string|null, budgetTier?: string|null, archived?: string|null, people?: list<string>}  $filters
     * @return Builder<Project>
     */
    public function query(array $filters): Builder
    {
        $query = $this->access->visible(Project::query())
            ->with(['formatOption', 'genreOption'])
            ->withCount(['checklistItems as checklist_done' => fn (Builder $q) => $q->where('done', true)]);

        if (($filters['archived'] ?? null) === 'only') {
            $query->onlyTrashed();
        }
        foreach (preg_split('/\s+/', trim((string) ($filters['q'] ?? ''))) ?: [] as $word) {
            if ($word === '') {
                continue;
            }
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($word)).'%';
            $query->where(fn (Builder $q) => $q
                ->whereRaw("lower(title) like ? escape '\\'", [$like])
                ->orWhereRaw("lower(coalesce(logline, '')) like ? escape '\\'", [$like])
                ->orWhereRaw("lower(coalesce(tagline, '')) like ? escape '\\'", [$like]));
        }
        $internal = $this->access->audience() === ProjectAccess::INTERNAL;
        foreach (['stage' => 'stage', 'origin' => 'origin', 'budgetTier' => 'budget_tier'] as $name => $column) {
            if ($name !== 'stage' && ! $internal) {
                continue;
            }
            if (is_string($filters[$name] ?? null)) {
                $query->where($column, $filters[$name]);
            }
        }
        foreach (['format', 'genre'] as $kind) {
            $value = $filters[$kind] ?? null;
            if (is_string($value)) {
                $query->where(preg_match(self::UUID, $value) ? $kind.'_option_id' : $kind, $value);
            }
        }
        foreach ($filters['people'] ?? [] as $userId) {
            $query->whereExists(fn (QueryBuilder $on) => $on->from('project_members')
                ->whereColumn('project_members.company_id', 'projects.company_id')
                ->whereColumn('project_members.project_id', 'projects.id')
                ->where('project_members.user_id', $userId));
        }

        return $query;
    }
}
