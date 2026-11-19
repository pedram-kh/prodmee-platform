<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A viewing link in post or delivery (P2-05, DB-6): Frame.io, Vimeo, Drive; a label optionally. */
final class MediaLinkRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'collection' => ['required', 'string', 'in:post,delivery'],
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:2048'],
        ];
    }
}
