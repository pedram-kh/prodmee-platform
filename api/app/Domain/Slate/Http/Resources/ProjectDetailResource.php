<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project's page (P2-01, D6, D7): every one-pager field, the checklist (ticked items, who and
 * when), links, the comment count, who created it, and what you may do (`can`; the server decides,
 * so P2-02 can narrow it without changing the web).
 *
 * @property-read ProjectDetail $resource
 */
final class ProjectDetailResource extends JsonResource
{
    /** @return array{id: string, title: string, format: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, genre: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, stage: string, stageChangedAt: string, origin: string, budgetTier: string|null, language: string|null, episodes: string|null, territory: string|null, logline: string|null, tagline: string|null, concept: string|null, whyNow: string|null, references: string|null, participants: string|null, packaging: string|null, notes: string|null, createdBy: array{id: string, name: string}|null, checklist: array{done: int, total: int, items: list<array{key: string, doneBy: array{id: string, name: string}|null, doneAt: string|null}>}, links: list<array{id: string, label: string|null, url: string}>, commentCount: int, createdAt: string, updatedAt: string, archivedAt: string|null, can: array{update: bool, archive: bool, restore: bool}} */
    public function toArray(Request $request): array
    {
        $d = $this->resource;
        $p = $d->project;
        $person = fn (?string $id): ?array => $id === null ? null : ['id' => $id, 'name' => $d->people[$id]->name ?? ''];
        $items = array_values(array_map(fn (ProjectChecklistItem $i) => [
            'key' => $i->item_key,
            'doneBy' => $person($i->done_by),
            'doneAt' => $i->done_at?->toIso8601ZuluString(),
        ], array_filter($d->checklist, fn (ProjectChecklistItem $i) => $i->done)));

        return [
            'id' => $p->id,
            'title' => $p->title,
            'format' => ChoiceShape::of($p->format, $p->formatOption),
            'genre' => ChoiceShape::of($p->genre, $p->genreOption),
            'stage' => $p->stage,
            'stageChangedAt' => $p->stage_changed_at->toIso8601ZuluString(),
            'origin' => $p->origin,
            'budgetTier' => $p->budget_tier,
            'language' => $p->language,
            'episodes' => $p->episodes,
            'territory' => $p->territory,
            'logline' => $p->logline,
            'tagline' => $p->tagline,
            'concept' => $p->concept,
            'whyNow' => $p->why_now,
            'references' => $p->references_text,
            'participants' => $p->participants,
            'packaging' => $p->packaging,
            'notes' => $p->notes,
            'createdBy' => $person($p->created_by),
            'checklist' => ['done' => count($items), 'total' => 27, 'items' => $items],
            'links' => array_map(fn (ProjectLink $l) => ['id' => $l->id, 'label' => $l->label, 'url' => $l->url], $d->links),
            'commentCount' => $d->commentCount,
            'createdAt' => $p->created_at->toIso8601ZuluString(),
            'updatedAt' => $p->updated_at->toIso8601ZuluString(),
            'archivedAt' => $p->deleted_at?->toIso8601ZuluString(),
            'can' => $d->can,
        ];
    }
}
