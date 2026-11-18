<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A buyer (P2-04): the platform's name is required on create; the rest is optional. */
final class BuyerRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $create = $this->isMethod('post');

        return [
            'platform' => [$create ? 'required' : 'sometimes', 'string', 'max:120', 'regex:/\S/'],
            'contact' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contactRole' => ['sometimes', 'nullable', 'string', 'max:120'],
            'territory' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
