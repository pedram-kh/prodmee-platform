<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\Story;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A story in the admin console (P4, P10): what moderation needs, never a material or a thread.
 *
 * @property-read Story $resource
 */
final class AdminStoryResource extends JsonResource
{
    /**
     * @return array{id: string, title: string, logline: string, format: string, status: string, penName: string, writerUserId: string, publishedAt: string|null, withdrawnAt: string|null, withdrawnByProdmee: bool, withdrawReason: string|null}
     */
    public function toArray(Request $request): array
    {
        $s = $this->resource;
        $byProdmee = $s->withdrawn_by !== null && $s->withdrawn_by !== $s->writer->user_id;

        return [
            'id' => $s->id,
            'title' => $s->title,
            'logline' => $s->logline,
            'format' => $s->format,
            'status' => $s->status->value,
            'penName' => $s->writer->pen_name,
            'writerUserId' => $s->writer->user_id,
            'publishedAt' => $s->published_at?->toIso8601ZuluString(),
            'withdrawnAt' => $s->withdrawn_at?->toIso8601ZuluString(),
            'withdrawnByProdmee' => $byProdmee,
            'withdrawReason' => $byProdmee ? $s->withdraw_reason : null,
        ];
    }
}
