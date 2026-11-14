<?php

namespace App\Domain\Sicala\Http\Resources;

use App\Domain\Sicala\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A conversation in the list (P1-06, C7).
 *
 * @property Conversation $resource
 */
final class ConversationResource extends JsonResource
{
    /** @return array{id: string, title: string|null, titleSource: string|null, status: string, lastMessageAt: string|null, createdAt: string} */
    public function toArray(Request $request): array
    {
        $c = $this->resource;

        return [
            'id' => $c->id,
            'title' => $c->title,
            'titleSource' => $c->title_source,
            'status' => $c->status->value,
            'lastMessageAt' => $c->last_message_at?->toIso8601String(),
            'createdAt' => $c->created_at->toIso8601String(),
        ];
    }
}
