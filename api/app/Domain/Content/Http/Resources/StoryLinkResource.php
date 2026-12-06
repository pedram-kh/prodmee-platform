<?php

namespace App\Domain\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A short-lived link to open a material (P4): 60 seconds for a document; a video's playback URL
 * (`video` true) 15 minutes, asked again when it expires.
 *
 * @property-read LinkView $resource
 */
final class StoryLinkResource extends JsonResource
{
    /** @return array{url: string, expiresAt: string, video: bool} */
    public function toArray(Request $request): array
    {
        return ['url' => $this->resource->url, 'expiresAt' => $this->resource->expiresAt, 'video' => $this->resource->video];
    }
}
