<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Services\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project as a card or a row of the list (P2-01, D5, D6): what the board and the list show.
 * `checklist.done` counts ticked items; `archivedAt` is set for an archived project. For an
 * external (`audience: external`, P2-02 D5) `origin` and `budgetTier` are null. `people`: the
 * first four people on the project and `peopleCount` all of them (P8).
 *
 * @property-read ProjectCard $resource
 */
final class ProjectResource extends JsonResource
{
    /** @return array{id: string, title: string, format: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, genre: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, stage: string, stageChangedAt: string, audience: string, origin: string|null, budgetTier: string|null, logline: string|null, tagline: string|null, checklist: array{done: int, total: int}, people: AnonymousResourceCollection, peopleCount: int, createdAt: string, updatedAt: string, archivedAt: string|null} */
    public function toArray(Request $request): array
    {
        $card = $this->resource;
        $p = $card->project;
        $done = $p->getAttribute('checklist_done');
        $internal = app(ProjectAccess::class)->audience() === ProjectAccess::INTERNAL;

        return [
            'id' => $p->id,
            'title' => $p->title,
            'format' => ChoiceShape::of($p->format, $p->formatOption),
            'genre' => ChoiceShape::of($p->genre, $p->genreOption),
            'stage' => $p->stage,
            'stageChangedAt' => $p->stage_changed_at->toIso8601ZuluString(),
            'audience' => $internal ? 'internal' : 'external',
            'origin' => $internal ? $p->origin : null,
            'budgetTier' => $internal ? $p->budget_tier : null,
            'logline' => $p->logline,
            'tagline' => $p->tagline,
            'checklist' => ['done' => is_numeric($done) ? (int) $done : 0, 'total' => 27],
            'people' => ProjectPersonResource::collection($card->people),
            'peopleCount' => $card->peopleCount,
            'createdAt' => $p->created_at->toIso8601ZuluString(),
            'updatedAt' => $p->updated_at->toIso8601ZuluString(),
            'archivedAt' => $p->deleted_at?->toIso8601ZuluString(),
        ];
    }
}
