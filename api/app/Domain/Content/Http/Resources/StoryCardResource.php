<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\Story;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A published story on Discover (P4): its public fields and the writer's pen name.
 *
 * @property-read Story $resource
 */
final class StoryCardResource extends JsonResource
{
    /**
     * @return array{id: string, title: string, format: string, genre: string|null, language: string, logline: string, tagline: string|null, productionStage: string, stagePercent: int, status: string, penName: string, publishedAt: string|null}
     */
    public function toArray(Request $request): array
    {
        $s = $this->resource;

        return [
            'id' => $s->id,
            'title' => $s->title,
            'format' => $s->format,
            'genre' => $s->genre,
            'language' => $s->language,
            'logline' => $s->logline,
            'tagline' => $s->tagline,
            'productionStage' => $s->production_stage->value,
            'stagePercent' => $s->production_stage->percent(),
            'status' => $s->status->value,
            'penName' => $s->writer->pen_name,
            'publishedAt' => $s->published_at?->toIso8601ZuluString(),
        ];
    }
}
