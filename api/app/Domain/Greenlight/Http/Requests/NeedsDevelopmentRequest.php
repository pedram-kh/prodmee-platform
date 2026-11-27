<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Needs development (P3, T6): an optional note for the decision log. */
final class NeedsDevelopmentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['note' => ['sometimes', 'nullable', 'string', 'max:2000']];
    }
}
