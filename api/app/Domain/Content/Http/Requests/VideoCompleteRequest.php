<?php

namespace App\Domain\Content\Http\Requests;

use App\Domain\Content\Enums\DocumentKind;
use App\Domain\Content\Enums\MaterialVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** P4: complete a story video: every part's number and ETag, and the material's label, kind, visibility. */
final class VideoCompleteRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'kind' => ['required', 'string', Rule::enum(DocumentKind::class)],
            'visibility' => ['required', 'string', Rule::enum(MaterialVisibility::class)],
            'parts' => ['required', 'array', 'min:1', 'max:10000'],
            'parts.*.partNumber' => ['required', 'integer', 'min:1', 'max:10000', 'distinct'],
            'parts.*.etag' => ['required', 'string', 'max:200'],
        ];
    }

    /** @return array{name: string, kind: string, visibility: string} */
    public function meta(): array
    {
        return [
            'name' => trim($this->string('name')->toString()),
            'kind' => $this->string('kind')->toString(),
            'visibility' => $this->string('visibility')->toString(),
        ];
    }

    /** @return list<array{partNumber: int, etag: string}> */
    public function parts(): array
    {
        $parts = [];
        foreach ((array) $this->input('parts') as $part) {
            if (is_array($part) && is_numeric($part['partNumber'] ?? null) && is_string($part['etag'] ?? null)) {
                $parts[] = ['partNumber' => (int) $part['partNumber'], 'etag' => $part['etag']];
            }
        }

        return $parts;
    }
}
