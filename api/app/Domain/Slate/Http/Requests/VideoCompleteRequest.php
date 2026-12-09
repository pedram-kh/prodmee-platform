<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Complete a video upload (P2-05): every part's number and the ETag storage gave it. */
final class VideoCompleteRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'collection' => ['required', 'string', 'in:post,delivery,general'],
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'parts' => ['required', 'array', 'min:1', 'max:10000'],
            'parts.*.partNumber' => ['required', 'integer', 'min:1', 'max:10000', 'distinct'],
            'parts.*.etag' => ['required', 'string', 'max:200'],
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
