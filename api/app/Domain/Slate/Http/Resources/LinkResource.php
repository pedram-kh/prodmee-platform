<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\ProjectLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project's link (P2-01, D7).
 *
 * @property-read ProjectLink $resource
 */
final class LinkResource extends JsonResource
{
    /** @return array{id: string, label: string|null, url: string} */
    public function toArray(Request $request): array
    {
        return ['id' => $this->resource->id, 'label' => $this->resource->label, 'url' => $this->resource->url];
    }
}
