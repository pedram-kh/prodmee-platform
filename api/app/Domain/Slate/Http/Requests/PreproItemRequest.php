<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A new pre-production item (P2-05): its list and name; a detail and a cost in minor units optionally. */
final class PreproItemRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $max = config('prodmee.slate.budget.max_minor');
        assert(is_int($max));

        return [
            'list' => ['required', 'string', 'in:cast,crew,locations,equipment'],
            'name' => ['required', 'string', 'max:160', 'regex:/\S/'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:500'],
            'costMinor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.$max],
        ];
    }
}
