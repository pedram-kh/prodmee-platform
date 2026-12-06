<?php

namespace App\Domain\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * P4 run 2: a counter (the writer) or a revision (the producer): up to 10 terms and a note; at
 * least one of the two. Also an accept's or a decline's optional note (no terms).
 */
final class OfferAnswerRequest extends FormRequest
{
    use OfferTermsRules;

    protected function prepareForValidation(): void
    {
        if (! $this->has('terms')) {
            $this->merge(['terms' => []]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return self::termRules(0);
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $v): void {
            if ($v->errors()->any() || ! $this->routeIs('v1.me.offers.counter', 'v1.content.offers.revise')) {
                return;
            }
            $data = $v->getData();
            $note = $data['note'] ?? null;
            if (($data['terms'] ?? []) === [] && (! is_string($note) || trim($note) === '')) {
                $v->errors()->add('note', __('validation.required', ['attribute' => 'note']));
            }
        }];
    }
}
