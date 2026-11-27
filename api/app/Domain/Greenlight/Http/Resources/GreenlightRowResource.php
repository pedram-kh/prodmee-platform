<?php

namespace App\Domain\Greenlight\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A pipeline on the Greenlight page (P9 = A): the project's id, title, format and genre only (C1), the
 * stage, outcome and round, whether it waits for the person's vote, and whether they may open the
 * project itself (else the pipeline's own page).
 *
 * @property-read GreenlightRowView $resource
 */
final class GreenlightRowResource extends JsonResource
{
    /** @return array{projectId: string, title: string, format: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, genre: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, archived: bool, stage: string, status: string, round: int, devLoops: int, waitingForMe: bool, openProject: bool, updatedAt: string} */
    public function toArray(Request $request): array
    {
        $g = $this->resource->greenlight;
        $p = $this->resource->project;

        return [
            'projectId' => $p->id,
            'title' => $p->title,
            'format' => $p->format,
            'genre' => $p->genre,
            'archived' => $p->archived,
            'stage' => $g->stage,
            'status' => $g->status,
            'round' => $g->round,
            'devLoops' => $g->dev_loops,
            'waitingForMe' => $this->resource->waiting,
            'openProject' => $this->resource->insider,
            'updatedAt' => $g->updated_at->toIso8601ZuluString(),
        ];
    }
}
