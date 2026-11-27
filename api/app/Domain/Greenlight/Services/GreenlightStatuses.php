<?php

namespace App\Domain\Greenlight\Services;

use App\Domain\Greenlight\Models\Greenlight;

/**
 * What other domains may read about pipelines (STANDARDS §5.1; P3 walk F7): the status and stage of
 * the current company's projects' pipelines, for the board's and the list's cards. The caller decides
 * who sees them (internal people only).
 */
final class GreenlightStatuses
{
    /**
     * @param  list<string>  $projectIds
     * @return array<string, array{status: string, stage: string}> project id => its pipeline's status and stage
     */
    public function of(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }
        $list = [];
        foreach (Greenlight::query()->whereIn('project_id', $projectIds)->get(['project_id', 'status', 'stage']) as $g) {
            $list[$g->project_id] = ['status' => $g->status, 'stage' => $g->stage];
        }

        return $list;
    }
}
