<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project as a card or a row of the list (P2-01, D5, D6): what the board and the list show.
 * `checklist.done` counts ticked items; `archivedAt` is set for an archived project.
 *
 * @property-read Project $resource
 */
final class ProjectResource extends JsonResource
{
    /** @return array{id: string, title: string, format: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, genre: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, stage: string, stageChangedAt: string, origin: string, budgetTier: string|null, logline: string|null, tagline: string|null, checklist: array{done: int, total: int}, createdAt: string, updatedAt: string, archivedAt: string|null} */
    public function toArray(Request $request): array
    {
        $p = $this->resource;
        $done = $p->getAttribute('checklist_done');

        return [
            'id' => $p->id,
            'title' => $p->title,
            'format' => ChoiceShape::of($p->format, $p->formatOption),
            'genre' => ChoiceShape::of($p->genre, $p->genreOption),
            'stage' => $p->stage,
            'stageChangedAt' => $p->stage_changed_at->toIso8601ZuluString(),
            'origin' => $p->origin,
            'budgetTier' => $p->budget_tier,
            'logline' => $p->logline,
            'tagline' => $p->tagline,
            'checklist' => ['done' => is_numeric($done) ? (int) $done : 0, 'total' => 27],
            'createdAt' => $p->created_at->toIso8601ZuluString(),
            'updatedAt' => $p->updated_at->toIso8601ZuluString(),
            'archivedAt' => $p->deleted_at?->toIso8601ZuluString(),
        ];
    }
}
