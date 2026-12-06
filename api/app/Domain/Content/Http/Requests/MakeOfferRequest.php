<?php

namespace App\Domain\Content\Http\Requests;

use App\Domain\Content\Enums\DealType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** P4 run 2: an offer (P6 = A): a deal type, exclusive or not, a window of 1–36 months, 1–10 terms. */
final class MakeOfferRequest extends FormRequest
{
    use OfferTermsRules;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'dealType' => ['required', 'string', Rule::in(DealType::values())],
            'exclusive' => ['required', 'boolean'],
            'termMonths' => ['required', 'integer', 'min:1', 'max:36'],
        ] + self::termRules(1);
    }

    /** @return array{deal_type: string, exclusive: bool, term_months: int, terms: list<array{label: string, value: string}>, note: string|null} */
    public function offer(): array
    {
        $type = $this->validated('dealType');
        assert(is_string($type));

        return [
            'deal_type' => $type,
            'exclusive' => $this->boolean('exclusive'),
            'term_months' => $this->integer('termMonths'),
            'terms' => $this->terms(),
            'note' => $this->note(),
        ];
    }
}
