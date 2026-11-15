<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A company's own format or genre (C7): its name as typed, whether it is hidden, and how many
 * projects (archived included) use it, so Settings offers Delete only when none does.
 *
 * @property-read OptionView $resource
 */
final class ProjectOptionResource extends JsonResource
{
    /** @return array{id: string, kind: string, name: string, hidden: bool, usage: int} */
    public function toArray(Request $request): array
    {
        $o = $this->resource->option;

        return [
            'id' => $o->id,
            'kind' => $o::kind(),
            'name' => $o->name,
            'hidden' => $o->hidden_at !== null,
            'usage' => $this->resource->usage,
        ];
    }
}
