<?php

namespace App\Domain\Sicala\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One item of a conversation: the person's text or Sícala's reply, with the reply's tool runs
 * (P1-06, C7), and the documents the person attached to their message (P2-03: names as they saw
 * them; never the content).
 *
 * @property-read TranscriptItemView $resource
 */
final class TranscriptItemResource extends JsonResource
{
    /** @return array{id: string, role: 'user'|'assistant', text: string, createdAt: string, toolRuns: AnonymousResourceCollection, documents: list<array{id: string, name: string}>} */
    public function toArray(Request $request): array
    {
        $item = $this->resource;
        /** @var 'user'|'assistant' $role */
        $role = $item->role;

        return [
            'id' => $item->id,
            'role' => $role,
            'text' => $item->text,
            'createdAt' => $item->createdAt,
            'toolRuns' => ToolRunResource::collection($item->toolRuns),
            'documents' => $item->documents,
        ];
    }
}
