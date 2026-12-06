<?php

namespace App\Domain\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A story video upload's parts (P4): `urls` to PUT each part to, and `received`, the parts storage
 * already has (to resume).
 *
 * @property-read StoryVideoPartsView $resource
 */
final class StoryVideoPartsResource extends JsonResource
{
    /** @return array{urls: list<array{partNumber: int, url: string}>, received: list<array{partNumber: int, etag: string, size: int}>} */
    public function toArray(Request $request): array
    {
        return ['urls' => $this->resource->urls, 'received' => $this->resource->received];
    }
}
