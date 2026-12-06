<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Services\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * A project as a card or a row of the list (P2-01, D5, D6): what the board and the list show.
 * `checklist.done` counts ticked items; `archivedAt` is set for an archived project. For an
 * external (`audience: external`, P2-02 D5) `origin` and `budgetTier` are null. `people`: the
 * first four people on the project and `peopleCount` all of them (P8). `cover` (P2-03): the card's
 * strip and the hero image, short-lived URLs, or null. `partners` (CH-011 X9): the active partner
 * companies of the company's own project, for its internal people; empty otherwise.
 *
 * @property-read ProjectCard $resource
 */
final class ProjectResource extends JsonResource
{
    /** @return array{id: string, title: string, format: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, genre: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, stage: string, stageChangedAt: string, audience: 'internal'|'external'|'partner_read'|'partner_edit', sharedBy: array{id: string, name: string}|null, coprod: bool, origin: string|null, budgetTier: string|null, productionType: string|null, logline: string|null, tagline: string|null, checklist: array{done: int, total: int}, people: AnonymousResourceCollection, peopleCount: int, cover: array{card: string, hero: string}|null, createdAt: string, updatedAt: string, archivedAt: string|null, canArchive: bool, greenlight: array{status: string, stage: string}|null, partners: list<array{id: string, name: string}>} */
    public function toArray(Request $request): array
    {
        $card = $this->resource;
        $p = $card->project;
        $done = $p->getAttribute('checklist_done');
        $audience = $card->audience;

        return [
            'id' => $p->id,
            'title' => $p->title,
            'format' => ChoiceShape::of($p->format, $p->formatOption),
            'genre' => ChoiceShape::of($p->genre, $p->genreOption),
            'stage' => $p->stage,
            'stageChangedAt' => $p->stage_changed_at->toIso8601ZuluString(),
            'audience' => $audience,
            'sharedBy' => $card->sharedBy,
            'coprod' => $card->coprod,
            'origin' => ProjectAccess::seesNotes($audience) ? $p->origin : null,
            'budgetTier' => ProjectAccess::seesBudget($audience) ? $p->budget_tier : null,
            'productionType' => ProjectAccess::seesProductionType($audience) ? $p->production_type : null,
            'logline' => $p->logline,
            'tagline' => $p->tagline,
            'checklist' => ['done' => is_numeric($done) ? (int) $done : 0, 'total' => 27],
            'people' => ProjectPersonResource::collection($card->people),
            'peopleCount' => $card->peopleCount,
            'cover' => $card->cover === null ? null : ['card' => $card->cover->sm, 'hero' => $card->cover->lg],
            'createdAt' => $p->created_at->toIso8601ZuluString(),
            'updatedAt' => $p->updated_at->toIso8601ZuluString(),
            'archivedAt' => $p->deleted_at?->toIso8601ZuluString(),
            // CH-007 F2: whether this person may archive it (a live project) or restore it (an
            // archived one), by the existing rules (ProjectPolicy): the board's Archived column
            // lets a card be dragged in or out only when this is true. For a manager the check reads
            // no rows (ProjectAccess::sees); for anyone else it stops at manages().
            'canArchive' => Gate::allows($p->trashed() ? 'restore' : 'archive', $p),
            // P3 walk F7: the greenlight status pill, for the project's own company only (an
            // external, a partner and a client page never get it).
            'greenlight' => $audience === ProjectAccess::INTERNAL ? $card->greenlight : null,
            // CH-011 X9: the active partner companies' names (the card's partner icon), for the
            // project's own company only.
            'partners' => $audience === ProjectAccess::INTERNAL ? $card->partners : [],
        ];
    }
}
