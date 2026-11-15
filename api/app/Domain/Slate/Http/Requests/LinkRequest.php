<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A link: an optional label and a web address (normalised and checked by ManageLinks). */
final class LinkRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:2040'],
        ];
    }
}
