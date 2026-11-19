<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Platform\Services\VideoTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A started video upload (P2-05, D-B6): send `partCount` parts of `partBytes` (the last one shorter),
 * three at a time, each to a URL asked for in batches, keeping each part's ETag; then complete.
 *
 * @property-read VideoTicket $resource
 */
final class VideoTicketResource extends JsonResource
{
    /** @return array{id: string, partBytes: int, partCount: int} */
    public function toArray(Request $request): array
    {
        return ['id' => $this->resource->id, 'partBytes' => $this->resource->partBytes, 'partCount' => $this->resource->partCount];
    }
}
