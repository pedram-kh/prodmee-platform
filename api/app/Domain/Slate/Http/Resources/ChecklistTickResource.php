<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ticked checklist item: its key, who ticked it (null once the account is gone) and when (D7).
 *
 * @property-read ChecklistTick $resource
 */
final class ChecklistTickResource extends JsonResource
{
    /** @return array{key: string, doneBy: array{id: string, name: string}|null, doneAt: string|null} */
    public function toArray(Request $request): array
    {
        $t = $this->resource;

        return [
            'key' => $t->item->item_key,
            'doneBy' => $t->by === null ? null : ['id' => $t->by->id, 'name' => $t->by->name],
            'doneAt' => $t->item->done_at?->toIso8601ZuluString(),
        ];
    }
}
