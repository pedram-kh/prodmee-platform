<?php

namespace App\Domain\Slate\Services;

/**
 * The project on the person's screen, for Sícala's context (P2-01, D8): id, title and stage code,
 * only when the person can see it (ProjectAccess); otherwise nothing. Small and stable, so it
 * belongs in the context; everything else is get_project's (the P1-06 rule).
 */
final class CurrentProject
{
    public function __construct(private readonly ProjectAccess $access, private readonly PartnerAccess $partners) {}

    /** @return array{id: string, title: string, stage: string, archived: bool}|null */
    public function summary(?string $projectId): ?array
    {
        if ($projectId === null) {
            return null;
        }
        // P2-02 half 2 (D16): a project shared with the company too.
        $project = $this->access->find($projectId) ?? $this->partners->find($projectId);

        return $project === null ? null : ['id' => $project->id, 'title' => $project->title, 'stage' => $project->stage, 'archived' => $project->trashed()];
    }
}
