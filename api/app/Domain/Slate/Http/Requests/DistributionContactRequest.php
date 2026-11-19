<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A distribution contact (P2-05, DB-8 = A): a name and a group; an email optionally (RFC). */
final class DistributionContactRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $create = $this->isMethod('post');

        return [
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:160', 'regex:/\S/'],
            'email' => ['sometimes', 'nullable', 'string', 'max:254', 'email:rfc'],
            'group' => [$create ? 'required' : 'sometimes', 'string', 'in:cast,crew,other'],
        ];
    }
}
