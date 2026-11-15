<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\ProjectOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A company's own format or genre (C7): its name as typed, whether it is hidden, and how many
 * projects (archived included) use it, so Settings offers Delete only when none does.
 *
 * @property-read ProjectOption $resource
 */
final class ProjectOptionResource extends JsonResource
{
    /** @return array{id: string, kind: string, name: string, hidden: bool, usage: int} */
    public function toArray(Request $request): array
    {
        $usage = $this->resource->getAttribute('usage');

        return [
            'id' => $this->resource->id,
            'kind' => $this->resource::kind(),
            'name' => $this->resource->name,
            'hidden' => $this->resource->hidden_at !== null,
            'usage' => is_int($usage) ? $usage : 0,
        ];
    }
}
