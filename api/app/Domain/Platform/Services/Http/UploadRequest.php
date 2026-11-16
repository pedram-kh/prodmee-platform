<?php

namespace App\Domain\Platform\Services\Http;

use App\Domain\Platform\Services\FileCollection;
use App\Domain\Platform\Services\FileCollections;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Asking to upload into a collection: the declared type must be one the collection allows and the
 * declared size within its maximum for that type (D6; P2-03: images in a document collection have a
 * lower maximum). Each owning domain extends it and names its collection.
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
        $type = $this->input('contentType');
        $max = is_string($type) ? $collection->maxBytesFor($type) : $collection->maxBytes;

        return [
            'contentType' => ['required', 'string', 'in:'.implode(',', $this->allowedTypes())],
            'sizeBytes' => ['required', 'integer', 'min:1', 'max:'.$max],
        ];
    }

    /**
     * The types this request accepts: the collection's, unless the owning domain narrows them.
     *
     * @return list<string>
     */
    public function allowedTypes(): array
    {
        return $this->fileCollection()->types;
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
