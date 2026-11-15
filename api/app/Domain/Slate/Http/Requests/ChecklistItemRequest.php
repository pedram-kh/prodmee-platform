<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Services\SlateLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tick or untick an item: the value wanted, never "flip" (P2-01, D7). The item key in the address
 * must be one of the 27 (422 otherwise).
 */
final class ChecklistItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['itemKey' => $this->route('itemKey')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'done' => ['required', 'boolean'],
            'itemKey' => ['required', 'string', Rule::in(app(SlateLists::class)->checklistKeys())],
        ];
    }
}
