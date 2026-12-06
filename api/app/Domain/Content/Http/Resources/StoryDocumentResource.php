<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\StoryDocument;
use App\Domain\Platform\Services\DocumentFacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A material as its writer sees it (P4): label, kind, Public/Gated, and its file's state.
 *
 * @property-read array{document: StoryDocument, file: DocumentFacts|null} $resource
 */
final class StoryDocumentResource extends JsonResource
{
    /**
     * @return array{id: string, name: string, kind: string, visibility: string, position: int, status: string, reason: string|null, type: string|null, sizeBytes: int|null, pages: int|null, fileName: string|null}
     */
    public function toArray(Request $request): array
    {
        $d = $this->resource['document'];
        $f = $this->resource['file'];

        return [
            'id' => $d->id,
            'name' => $d->name,
            'kind' => $d->kind->value,
            'visibility' => $d->visibility->value,
            'position' => $d->position,
            'status' => $f === null ? 'missing' : $f->status,
            'reason' => $f?->rejectionReason,
            'type' => $f?->mimeType,
            'sizeBytes' => $f?->sizeBytes,
            'pages' => $f?->pages,
            'fileName' => $f?->originalName,
        ];
    }
}
