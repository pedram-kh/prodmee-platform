<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The person's subscribe link (CH-010 T6): whether they have one, its address (shown to them again
 * each time they ask, from the encrypted copy, as share links are), what it includes, when it was
 * last read (K3: the time only), and whether the company allows links (P8).
 *
 * @property-read array{enabled: bool, url: string|null, includeTasks: bool, lastUsedAt: string|null, allowed: bool} $resource
 */
final class CalendarFeedResource extends JsonResource
{
    /** @return array{enabled: bool, url: string|null, includeTasks: bool, lastUsedAt: string|null, allowed: bool} */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
