<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A change to a pre-production item (P2-05): its name, detail or cost (minor units, never negative). */
final class PreproItemUpdateRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $max = config('prodmee.slate.budget.max_minor');
        assert(is_int($max));

        return [
            'name' => ['sometimes', 'string', 'max:160', 'regex:/\S/'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:500'],
            'costMinor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.$max],
        ];
    }
}
