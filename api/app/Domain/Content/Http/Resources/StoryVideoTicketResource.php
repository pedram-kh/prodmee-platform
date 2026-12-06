<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Platform\Services\VideoTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A started video upload for a story's material (P4, as a project's, P2-05): send `partCount` parts
 * of `partBytes`, each to a URL asked for in batches, keeping each part's ETag; then complete.
 *
 * @property-read VideoTicket $resource
 */
final class StoryVideoTicketResource extends JsonResource
{
    /** @return array{id: string, partBytes: int, partCount: int} */
    public function toArray(Request $request): array
    {
        return ['id' => $this->resource->id, 'partBytes' => $this->resource->partBytes, 'partCount' => $this->resource->partCount];
    }
}
