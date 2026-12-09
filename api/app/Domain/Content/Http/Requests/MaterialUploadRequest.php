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
            'sizeBytes' => ['required', 'integer', 'min:1', 'max:'.self::maxBytes()],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /** The collection's document limit (500 MB since LEGACY-01 Q6). */
    private static function maxBytes(): int
    {
        $max = config('prodmee.files.collections.story_document.max_bytes');

        return is_int($max) ? $max : 0;
    }
}
