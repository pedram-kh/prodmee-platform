<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Start a video upload in parts (P2-05, D-B6): post, delivery or Files (LEGACY-01 Q5), MP4 or MOV, up to 5 GB. */
final class VideoUploadRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'collection' => ['required', 'string', 'in:post,delivery,general'],
            'contentType' => ['required', 'string', 'in:video/mp4,video/quicktime'],
            'sizeBytes' => ['required', 'integer', 'min:1', 'max:'.(5 * 1024 * 1024 * 1024)],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
