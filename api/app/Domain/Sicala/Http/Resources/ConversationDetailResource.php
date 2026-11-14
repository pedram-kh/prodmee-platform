<?php

namespace App\Domain\Sicala\Http\Resources;

use App\Domain\Sicala\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A conversation with its transcript (P1-06, C7).
 *
 * @property Conversation $resource
 */
final class ConversationDetailResource extends JsonResource
{
    /**
     * @param  list<array{id: string, role: 'user'|'assistant', text: string, createdAt: string, toolRuns: list<array{id: string, tool: string, risk: string, status: string, reason: string|null, error: string|null, summary: array<string, string>}>}>  $items
     */
    public function __construct(Conversation $conversation, private readonly array $items)
    {
        parent::__construct($conversation);
    }

    /**
     * @return array{id: string, title: string|null, titleSource: string|null, status: string, lastMessageAt: string|null, createdAt: string, items: list<array{id: string, role: 'user'|'assistant', text: string, createdAt: string, toolRuns: list<array{id: string, tool: string, risk: string, status: string, reason: string|null, error: string|null, summary: array<string, string>}>}>}
     */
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
            'items' => $this->items,
        ];
    }
}
