<?php

namespace App\Domain\Slate\Services;

use App\Domain\Identity\Services\Profiles;
use App\Domain\Slate\Http\Resources\ProjectPerson;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Tenancy\Services\Companies;

/**
 * The people on projects (P2-02, D4, D5): name, photo and whether they are external; never an
 * email. Only people with an active membership of the company are shown: the rows of someone who
 * left or is disabled stay and give nothing (C6), and they are not listed.
 */
final class ProjectPeople
{
    public function __construct(private readonly Companies $companies, private readonly Profiles $profiles, private readonly ProjectAccess $access) {}

    /**
     * Everyone on a live project the current person can see, by name (P2-02, P9 = A: the people
     * filter's choices; nobody learns of people they share no project with).
     *
     * @return list<ProjectPerson>
     */
    public function onVisibleProjects(): array
    {
        /** @var list<string> $projectIds */
        $projectIds = $this->access->visible(Project::query())->pluck('id')->all();
        $unique = [];
        foreach ($this->forMany($projectIds) as $people) {
            foreach ($people as $person) {
                $unique[$person->id] = $person;
            }
        }
        $list = array_values($unique);
        usort($list, fn (ProjectPerson $a, ProjectPerson $b) => strcasecmp($a->name, $b->name) ?: strcmp($a->id, $b->id));

        return $list;
    }

    /** @return list<ProjectPerson> in the order they were added */
    public function of(string $projectId): array
    {
        return $this->forMany([$projectId])[$projectId] ?? [];
    }

    /**
     * People per project, in a fixed number of queries.
     *
     * @param  list<string>  $projectIds
     * @return array<string, list<ProjectPerson>>
     */
    public function forMany(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }
        $rows = ProjectMember::query()->whereIn('project_id', $projectIds)->orderBy('created_at')->orderBy('id')->get(['project_id', 'user_id']);
        $userIds = [];
        foreach ($rows as $row) {
            $userIds[$row->user_id] = $row->user_id;
        }
        $userIds = array_values($userIds);
        $roles = $this->companies->activeRoles($userIds);
        $cards = $this->profiles->cards(array_values(array_filter($userIds, fn (string $id) => isset($roles[$id]))));

        $people = [];
        foreach ($rows as $row) {
            $card = $cards[$row->user_id] ?? null;
            if ($card === null) {
                continue;
            }
            $people[$row->project_id][] = new ProjectPerson($row->user_id, $card->displayName, $card->photo?->toArray(), $roles[$row->user_id] === 'external');
        }

        return $people;
    }
}
