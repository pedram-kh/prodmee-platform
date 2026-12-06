<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Actions\ManageStories;
use App\Domain\Content\Models\Story;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A story as its writer sees it (P4): every field, its status, whether it can be edited, and (when
 * Prodmee unpublished it) the reason. `withdrawnByProdmee` is true when a platform admin withdrew it.
 *
 * @property-read Story $resource
 */
final class StoryResource extends JsonResource
{
    /**
     * @return array{id: string, title: string, format: string, genre: string|null, language: string, logline: string, tagline: string|null, concept: string|null, whyNow: string|null, references: string|null, productionStage: string, stagePercent: int, status: string, publishedAt: string|null, withdrawnAt: string|null, withdrawnByProdmee: bool, withdrawReason: string|null, editable: bool, interest: int, createdAt: string|null, updatedAt: string|null}
     */
    public function toArray(Request $request): array
    {
        $s = $this->resource;
        $byProdmee = $s->withdrawn_by !== null && $s->withdrawn_by !== $s->writer->user_id;

        return [
            'id' => $s->id,
            'title' => $s->title,
            'format' => $s->format,
            'genre' => $s->genre,
            'language' => $s->language,
            'logline' => $s->logline,
            'tagline' => $s->tagline,
            'concept' => $s->concept,
            'whyNow' => $s->why_now,
            'references' => $s->references_text,
            'productionStage' => $s->production_stage->value,
            'stagePercent' => $s->production_stage->percent(),
            'status' => $s->status->value,
            'publishedAt' => $s->published_at?->toIso8601ZuluString(),
            'withdrawnAt' => $s->withdrawn_at?->toIso8601ZuluString(),
            'withdrawnByProdmee' => $byProdmee,
            'withdrawReason' => $byProdmee ? $s->withdraw_reason : null,
            'editable' => ManageStories::editable($s),
            'interest' => (int) ($s->interestCount ?? 0),
            'createdAt' => $s->created_at?->toIso8601ZuluString(),
            'updatedAt' => $s->updated_at?->toIso8601ZuluString(),
        ];
    }
}
