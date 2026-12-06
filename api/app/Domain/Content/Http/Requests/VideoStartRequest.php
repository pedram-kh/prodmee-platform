<?php

namespace App\Domain\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** P4: start a story video upload in parts: MP4 or MOV, up to 5 GB (the writer's cap counts). */
final class VideoStartRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'contentType' => ['required', 'string', 'in:video/mp4,video/quicktime'],
            'sizeBytes' => ['required', 'integer', 'min:1', 'max:'.(5 * 1024 * 1024 * 1024)],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
