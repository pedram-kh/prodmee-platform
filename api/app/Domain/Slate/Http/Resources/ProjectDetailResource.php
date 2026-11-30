<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Services\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project's page (P2-01, D6, D7): every one-pager field, the checklist (ticked items, who and
 * when), links, the comment count, who created it, and what you may do (`can`; the server decides,
 * so P2-02 can narrow it without changing the web). For an external (`audience: external`, P2-02
 * D5) `origin`, `budgetTier` and `notes` are null and `commentCount` is 0.
 *
 * @property-read ProjectDetail $resource
 */
final class ProjectDetailResource extends JsonResource
{
    /** @return array{id: string, title: string, format: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, genre: array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null, stage: string, stageChangedAt: string, audience: 'internal'|'external'|'partner_read'|'partner_edit', sharedBy: array{id: string, name: string}|null, partnership: array{id: string, access: string}|null, coprod: bool, origin: string|null, budgetTier: string|null, productionType: string|null, language: string|null, episodes: string|null, territory: string|null, logline: string|null, tagline: string|null, concept: string|null, whyNow: string|null, references: string|null, participants: string|null, packaging: string|null, notes: string|null, createdBy: array{id: string, name: string}|null, checklist: array{done: int, total: int, items: AnonymousResourceCollection}, links: AnonymousResourceCollection, commentCount: int, createdAt: string, updatedAt: string, archivedAt: string|null, cover: array{card: string, hero: string}|null, can: array{update: bool, comment: bool, managePeople: bool, managePartners: bool, managePartnerPeople: bool, leave: bool, archive: bool, restore: bool, manageDocuments: bool, removeCover: bool, autofill: bool, share: bool, seeBudget: bool, editBudget: bool, seeShortlist: bool, editShortlist: bool, editPrepro: bool, seeMedia: bool, manageDistribution: bool}} */
    public function toArray(Request $request): array
    {
        $d = $this->resource;
        $p = $d->project;
        $ticks = array_values(array_map(
            fn (ProjectChecklistItem $i) => new ChecklistTick($i, $i->done_by === null ? null : ($d->people[$i->done_by] ?? null)),
            array_filter($d->checklist, fn (ProjectChecklistItem $i) => $i->done),
        ));
        $notes = ProjectAccess::seesNotes($d->audience);
        $creator = $p->created_by === null ? null : ($d->people[$p->created_by] ?? null);

        return [
            'id' => $p->id,
            'title' => $p->title,
            'format' => ChoiceShape::of($p->format, $p->formatOption),
            'genre' => ChoiceShape::of($p->genre, $p->genreOption),
            'stage' => $p->stage,
            'stageChangedAt' => $p->stage_changed_at->toIso8601ZuluString(),
            'audience' => $d->audience,
            'sharedBy' => $d->sharedBy,
            'partnership' => $d->partnership,
            'coprod' => $d->coprod,
            'origin' => $notes ? $p->origin : null,
            'budgetTier' => ProjectAccess::seesBudget($d->audience) ? $p->budget_tier : null,
            'productionType' => ProjectAccess::seesProductionType($d->audience) ? $p->production_type : null,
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
            'notes' => $notes ? $p->notes : null,
            'createdBy' => $creator === null ? null : ['id' => $creator->id, 'name' => $creator->name],
            'checklist' => ['done' => count($ticks), 'total' => 27, 'items' => ChecklistTickResource::collection($ticks)],
            'links' => LinkResource::collection($d->links),
            'commentCount' => $d->commentCount,
            'createdAt' => $p->created_at->toIso8601ZuluString(),
            'updatedAt' => $p->updated_at->toIso8601ZuluString(),
            'archivedAt' => $p->deleted_at?->toIso8601ZuluString(),
            'cover' => $d->cover === null ? null : ['card' => $d->cover->sm, 'hero' => $d->cover->lg],
            'can' => $d->can,
        ];
    }
}
