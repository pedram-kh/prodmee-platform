<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Services\SlateLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Tick or untick an item: the value wanted, never "flip" (P2-01, D7). The item key in the address
 * must be one of the 27 (422 on `itemKey` otherwise).
 */
final class ChecklistItemRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['done' => ['required', 'boolean']];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! in_array($this->route('itemKey'), app(SlateLists::class)->checklistKeys(), true)) {
                $validator->errors()->add('itemKey', (string) __('validation.in', ['attribute' => __('validation.attributes.itemKey')]));
            }
        }];
    }
}
