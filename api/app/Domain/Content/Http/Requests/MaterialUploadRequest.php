<?php

namespace App\Domain\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** P4: ask to upload a story material (a document; a video goes in parts). */
final class MaterialUploadRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var list<string> $types */
        $types = config('prodmee.files.collections.story_document.types');

        return [
            'contentType' => ['required', 'string', Rule::in(array_values(array_filter($types, fn (string $t) => ! str_starts_with($t, 'video/'))))],
            'sizeBytes' => ['required', 'integer', 'min:1', 'max:'.(50 * 1024 * 1024)],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
