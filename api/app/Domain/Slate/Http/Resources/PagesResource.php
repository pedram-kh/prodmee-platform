<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A PDF's first 24 pages as thumbnails, to pick a cover from (P2-06 C-S6, QC6 = C): `rendering`
 * while the worker renders them (ask again), `ready` with each page's picture (URLs valid 15
 * minutes), `unavailable` for a PDF that cannot be read.
 *
 * @property-read PagesView $resource
 */
final class PagesResource extends JsonResource
{
    /** @return array{status: 'ready'|'rendering'|'unavailable', pages: list<array{page: int, url: string}>} */
    public function toArray(Request $request): array
    {
        /** @var 'ready'|'rendering'|'unavailable' $status */
        $status = $this->resource->status;

        return ['status' => $status, 'pages' => $this->resource->pages];
    }
}
