<?php

namespace App\Domain\Platform\Services\Http;

use App\Domain\Platform\Services\FileCollection;
use App\Domain\Platform\Services\FileCollections;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Asking to upload into a collection: the declared type must be one the collection allows and the
 * declared size within its maximum (D6). Each owning domain extends it and names its collection.
 */
abstract class UploadRequest extends FormRequest
{
    abstract public function collectionName(): string;

    public function fileCollection(): FileCollection
    {
        return app(FileCollections::class)->get($this->collectionName());
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $collection = $this->fileCollection();

        return [
            'contentType' => ['required', 'string', 'in:'.implode(',', $collection->types)],
            'sizeBytes' => ['required', 'integer', 'min:1', 'max:'.$collection->maxBytes],
        ];
    }

    public function contentType(): string
    {
        return $this->string('contentType')->toString();
    }

    public function sizeBytes(): int
    {
        return $this->integer('sizeBytes');
    }
}
