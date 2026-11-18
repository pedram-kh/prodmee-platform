<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A document on a public page (P2-04, D-A3): its name, file type, pages and size; never a URL (each
 * is opened through the public endpoint's 60-second link), never who added it.
 *
 * @property-read PublicDocumentView $resource
 */
final class PublicDocumentResource extends JsonResource
{
    /** @return array{id: string, name: string, kind: string, pages: int|null, size: int|null} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;

        return ['id' => $v->id, 'name' => $v->name, 'kind' => $v->kind, 'pages' => $v->pages, 'size' => $v->size];
    }
}
