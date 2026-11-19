<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A video to play in the page (P2-05, QB8 = B, PQ3 = A): a URL valid 15 minutes; when it expires the
 * page asks again (access is checked again) and resumes where it was.
 *
 * @property-read PlaybackView $resource
 */
final class PlaybackResource extends JsonResource
{
    /** @return array{url: string, expiresAt: string} */
    public function toArray(Request $request): array
    {
        return ['url' => $this->resource->url, 'expiresAt' => $this->resource->expiresAt];
    }
}
