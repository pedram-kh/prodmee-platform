<?php

namespace App\Domain\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The Content badges (P4 run 2): `offers`, offers waiting for your side's answer; `requests`, access
 * requests waiting for the writer (always 0 for a producer).
 *
 * @property-read ContentCountsView $resource
 */
final class ContentCountsResource extends JsonResource
{
    /** @return array{offers: int, requests: int} */
    public function toArray(Request $request): array
    {
        return ['offers' => $this->resource->offers, 'requests' => $this->resource->requests];
    }
}
