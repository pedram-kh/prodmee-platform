<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Tenancy\Services\Companies;
use Illuminate\Foundation\Http\FormRequest;

/** A budget plan's currency (P2-05, QB10 = A): one of the company's supported currencies; nothing is converted. */
final class BudgetCurrencyRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['currency' => ['required', 'string', 'in:'.implode(',', app(Companies::class)->currencies())]];
    }
}
