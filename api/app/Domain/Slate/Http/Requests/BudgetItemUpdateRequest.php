<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A change to a budget line (P2-05, DB-3 = A): any of the label and the two amounts (minor units, never negative). */
final class BudgetItemUpdateRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $max = config('prodmee.slate.budget.max_minor');
        assert(is_int($max));

        return [
            'label' => ['sometimes', 'string', 'max:200', 'regex:/\S/'],
            'budgetMinor' => ['sometimes', 'integer', 'min:0', 'max:'.$max],
            'spentMinor' => ['sometimes', 'integer', 'min:0', 'max:'.$max],
        ];
    }
}
