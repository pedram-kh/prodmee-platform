<?php

namespace App\Domain\Slate\Services;

use App\Domain\Identity\Services\Profiles;
use App\Domain\Slate\Http\Resources\ProjectPerson;
use App\Domain\Slate\Models\Project;

/**
 * The people on projects (P2-02, D4, D5): name, photo and whether they are external; never an
 * email. Only people with an active membership of the company are shown: the rows of someone who
 * left or is disabled stay and give nothing (C6), and they are not listed.
 */
final class ProjectPeople
{
    public function __construct(private readonly Profiles $profiles, private readonly ProjectAccess $access, private readonly PartnerAccess $partners) {}

    /**
     * Everyone on a live project the current person can see, by name (P2-02, P9 = A: the people
     * filter's choices; nobody learns of people they share no project with). Shared projects count
     * (half 2): their people, both companies.
     *
     * @return list<ProjectPerson>
     */
    public function onVisibleProjects(): array
    {
        $projects = array_values($this->partners->boardQuery($this->access)->get()->all());
        $this->partners->attach($projects);
        $unique = [];
        foreach ($this->forProjects($projects) as $people) {
            foreach ($people as $person) {
                $unique[$person->id] = $person;
            }
        }
        $list = array_values($unique);
        usort($list, fn (ProjectPerson $a, ProjectPerson $b) => strcasecmp($a->name, $b->name) ?: strcmp($a->id, $b->id));

        return $list;
    }

    /** @return list<ProjectPerson> in the order they were added */
    public function of(Project $project): array
    {
        return $this->forProjects([$project])[$project->id] ?? [];
    }

    /**
     * People per project, both companies of a shared one (P12 = A), in a fixed number of queries.
     *
     * @param  list<Project>  $projects
     * @return array<string, list<ProjectPerson>>
     */
    public function forProjects(array $projects): array
    {
        if ($projects === []) {
            return [];
        }
        $rows = $this->partners->people($projects);
        $userIds = [];
        foreach ($rows as $list) {
            foreach ($list as $r) {
                $userIds[$r['userId']] = $r['userId'];
            }
        }
        $cards = $this->profiles->cards(array_values($userIds));

        $people = [];
        foreach ($rows as $projectId => $list) {
            foreach ($list as $r) {
                $card = $cards[$r['userId']] ?? null;
                if ($card !== null) {
                    $people[$projectId][] = new ProjectPerson($r['userId'], $card->displayName, $card->photo?->toArray(), $r['role'] === 'external');
                }
            }
        }

        return $people;
    }
}
