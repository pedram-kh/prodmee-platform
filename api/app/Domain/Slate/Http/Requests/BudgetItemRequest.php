<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A new budget line (P2-05, DB-3 = A): a label, and the budgeted and spent amounts in minor units of the
 * plan's currency (whole numbers, never negative; the web converts what a person types).
 */
final class BudgetItemRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $max = config('prodmee.slate.budget.max_minor');
        assert(is_int($max));

        return [
            'label' => ['required', 'string', 'max:200', 'regex:/\S/'],
            'budgetMinor' => ['sometimes', 'integer', 'min:0', 'max:'.$max],
            'spentMinor' => ['sometimes', 'integer', 'min:0', 'max:'.$max],
        ];
    }
}
