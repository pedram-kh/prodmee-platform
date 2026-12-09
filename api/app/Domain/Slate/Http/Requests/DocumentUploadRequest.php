<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Platform\Services\Http\UploadRequest;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Services\ProjectDocuments;

/**
 * Asking to upload a document (P2-03, D3): the collection, the type it accepts, the size within the
 * type's limit (500 MB since LEGACY-01 Q6, images 20 MB) and the file's name as the person sees it.
 */
final class DocumentUploadRequest extends UploadRequest
{
    public function collectionName(): string
    {
        return ProjectDocuments::FILES;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return parent::rules() + [
            'collection' => ['required', 'string', 'in:'.implode(',', ProjectDocument::COLLECTIONS)],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function collection(): string
    {
        return $this->string('collection')->toString();
    }

    public function fileName(): ?string
    {
        $name = $this->input('name');

        return is_string($name) ? $name : null;
    }
}
