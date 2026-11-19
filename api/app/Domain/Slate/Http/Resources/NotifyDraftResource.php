<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The addresses of a group for a mail draft in the person's own mail program (P2-05, DB-5): at most
 * 100; `capped` when the group has more (the page offers "Copy addresses" instead). Nothing else:
 * Prodmee sends nothing.
 *
 * @property-read NotifyDraftView $resource
 */
final class NotifyDraftResource extends JsonResource
{
    /** @return array{addresses: list<string>, total: int, capped: bool} */
    public function toArray(Request $request): array
    {
        return ['addresses' => $this->resource->addresses, 'total' => $this->resource->total, 'capped' => $this->resource->capped];
    }
}
