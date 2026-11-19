<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A video upload's parts (P2-05): `urls` to PUT each part to (asked for in batches), and `received`,
 * the parts storage already has (to resume after a dropped connection).
 *
 * @property-read VideoPartsView $resource
 */
final class VideoPartsResource extends JsonResource
{
    /** @return array{urls: list<array{partNumber: int, url: string}>, received: list<array{partNumber: int, etag: string, size: int}>} */
    public function toArray(Request $request): array
    {
        return ['urls' => $this->resource->urls, 'received' => $this->resource->received];
    }
}
