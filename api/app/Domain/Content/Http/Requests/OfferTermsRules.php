<?php

namespace App\Domain\Content\Http\Requests;

/**
 * Terms of an offer, a counter or a revision (P6 = A): at most 10 label/value pairs, text only
 * (no amounts are parsed: payment happens outside Prodmee, P9); a note of at most 2,000.
 */
trait OfferTermsRules
{
    /** @return array<string, list<mixed>> */
    protected static function termRules(int $min): array
    {
        return [
            'terms' => [$min > 0 ? 'required' : 'sometimes', 'array', 'min:'.$min, 'max:10'],
            'terms.*' => ['array:label,value'],
            'terms.*.label' => ['required', 'string', 'max:60'],
            'terms.*.value' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return list<array{label: string, value: string}> */
    public function terms(): array
    {
        $out = [];
        foreach ((array) $this->validated('terms') as $t) {
            assert(is_array($t) && is_string($t['label']) && is_string($t['value']));
            $out[] = ['label' => trim($t['label']), 'value' => trim($t['value'])];
        }

        return $out;
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }
}
