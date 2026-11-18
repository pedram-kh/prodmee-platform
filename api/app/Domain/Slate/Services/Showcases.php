<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Slate\Models\ShowcaseProject;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Who sees and changes showcases (P2-04, QA4, DA-T14): the company's own internal people, never an
 * external or a partner. Owners and admins see every showcase; anyone else only showcases whose
 * projects they all see (the others are not listed and answer 404). A showcase's projects are the
 * company's own projects the person sees; an unseen one is refused (403), never dropped.
 */
final class Showcases
{
    public function __construct(private readonly ProjectAccess $access, private readonly CurrentCompany $current) {}

    public function require(): void
    {
        if ($this->current->partnerGrant() !== null || $this->current->readOnly() || ! $this->access->internal()) {
            throw new AuthorizationException;
        }
    }

    /**
     * The showcases the person sees, newest first, each with its project ids in order.
     *
     * @return list<array{showcase: Showcase, projectIds: list<string>}>
     */
    public function list(): array
    {
        $this->require();
        $showcases = Showcase::query()->orderByDesc('created_at')->orderByDesc('id')->get();
        $links = $this->projectIds(array_values($showcases->map(fn (Showcase $s) => $s->id)->all()));
        $seen = $this->access->manages() ? null : $this->seenIds(array_merge([], ...array_values($links)));
        $list = [];
        foreach ($showcases as $showcase) {
            $ids = $links[$showcase->id] ?? [];
            if ($seen === null || array_diff($ids, $seen) === []) {
                $list[] = ['showcase' => $showcase, 'projectIds' => $ids];
            }
        }

        return $list;
    }

    /** @return array{showcase: Showcase, projectIds: list<string>}|null */
    public function find(string $id): ?array
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $id) !== 1) {
            return null;
        }
        foreach ($this->list() as $entry) {
            if ($entry['showcase']->id === $id) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * The projects for a showcase, in the order given: each must be one the person sees (403
     * otherwise, DA-T14), and live (409 project_archived).
     *
     * @param  list<string>  $ids
     * @return list<Project>
     */
    public function choose(array $ids): array
    {
        $found = $this->access->visible(Project::query()->withTrashed())->whereIn('id', $ids)->get()->keyBy('id');
        $projects = [];
        foreach ($ids as $id) {
            $project = $found->get($id) ?? throw new AuthorizationException;
            $projects[] = $project;
        }

        return $projects;
    }

    /**
     * Titles of projects by id (for the owner's list), archived included.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function titles(array $ids): array
    {
        /** @var array<string, string> $titles */
        $titles = $ids === [] ? [] : Project::query()->withTrashed()->whereIn('id', $ids)->pluck('title', 'id')->all();

        return $titles;
    }

    /**
     * @param  list<string>  $showcaseIds
     * @return array<string, list<string>>
     */
    private function projectIds(array $showcaseIds): array
    {
        $links = [];
        foreach (ShowcaseProject::query()->whereIn('showcase_id', $showcaseIds)->orderBy('position')->orderBy('id')->get(['showcase_id', 'project_id']) as $row) {
            $links[$row->showcase_id][] = $row->project_id;
        }

        return $links;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function seenIds(array $ids): array
    {
        /** @var list<string> $seen */
        $seen = $ids === [] ? [] : $this->access->visible(Project::query()->withTrashed())->whereIn('id', array_values(array_unique($ids)))->pluck('id')->all();

        return $seen;
    }
}
