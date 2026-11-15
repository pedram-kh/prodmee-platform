<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Project;

/** A project as a card (P2-01, D5, D6) with its first four people and how many there are (P2-02, P8). */
final readonly class ProjectCard
{
    /** @param  list<ProjectPerson>  $people */
    public function __construct(
        public Project $project,
        public array $people,
        public int $peopleCount,
    ) {}
}
