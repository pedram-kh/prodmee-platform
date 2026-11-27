<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** One check-list item (P3, I5): received (yes, no, N/A), result (pass, flag, N/A) and a note, each given explicitly. */
final class ChecklistItemRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['received' => ['sometimes', 'nullable', 'string', 'in:yes,no,na'], 'result' => ['sometimes', 'nullable', 'string', 'in:pass,flag,na'], 'note' => ['sometimes', 'nullable', 'string', 'max:2000']];
    }
}
