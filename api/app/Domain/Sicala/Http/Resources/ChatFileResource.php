<?php

namespace App\Domain\Sicala\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A file dropped into a Sícala conversation (P2-06 C-S5, D-C3): private to the conversation's
 * owner. `removedOn` is the day a file never filed into a project is removed (30 days after it was
 * added); null once filed. `reading` as a project document's (a PDF only).
 *
 * @property-read ChatFileView $resource
 */
final class ChatFileResource extends JsonResource
{
    /** @return array{id: string, name: string|null, mimeType: string, sizeBytes: int|null, pages: int|null, status: string, reading: string|null, filed: bool, removedOn: string|null} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;

        return [
            'id' => $v->id,
            'name' => $v->name,
            'mimeType' => $v->mimeType,
            'sizeBytes' => $v->sizeBytes,
            'pages' => $v->pages,
            'status' => $v->status,
            'reading' => $v->reading,
            'filed' => $v->filed,
            'removedOn' => $v->removedOn,
        ];
    }
}
