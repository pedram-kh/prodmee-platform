<?php

namespace App\Domain\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A published story as a producer's internal person sees it (P4): the card, the creative fields, the
 * writer's pen name and representation, and its materials with their lock (tenancy X13). Run 2:
 * the company's own request (`access`) and offer on it, and whether the person may ask or offer.
 *
 * @property-read StoryDetailView $resource
 */
final class StoryDetailResource extends JsonResource
{
    /**
     * @return array{id: string, title: string, format: string, genre: string|null, language: string, logline: string, tagline: string|null, concept: string|null, whyNow: string|null, references: string|null, productionStage: string, stagePercent: int, status: string, penName: string, representation: string|null, publishedAt: string|null, materials: list<array{id: string, name: string, kind: string, visibility: string, unlocked: bool, type: string|null, sizeBytes: int|null, pages: int|null}>, access: string|null, offerId: string|null, offerStatus: string|null, ownStory: bool, canRequest: bool, canOffer: bool}
     */
    public function toArray(Request $request): array
    {
        $s = $this->resource->story;
        $materials = [];
        foreach ($this->resource->materials as $m) {
            $file = $m['file'];
            $materials[] = [
                'id' => $m['document']->id,
                'name' => $m['document']->name,
                'kind' => $m['document']->kind->value,
                'visibility' => $m['document']->visibility->value,
                'unlocked' => $m['unlocked'] === true,
                'type' => $file === null ? null : (string) $file->mimeType,
                'sizeBytes' => $file === null ? null : (int) $file->sizeBytes,
                'pages' => $file === null || $file->pages === null ? null : (int) $file->pages,
            ];
        }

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
            'penName' => $s->writer->pen_name,
            'representation' => $s->writer->representation,
            'publishedAt' => $s->published_at?->toIso8601ZuluString(),
            'materials' => $materials,
            'access' => $this->resource->deal['access'],
            'offerId' => $this->resource->deal['offerId'],
            'offerStatus' => $this->resource->deal['offerStatus'],
            'ownStory' => (bool) $this->resource->deal['ownStory'],
            'canRequest' => (bool) $this->resource->deal['canRequest'],
            'canOffer' => (bool) $this->resource->deal['canOffer'],
        ];
    }
}
