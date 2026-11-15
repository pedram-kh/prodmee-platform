<?php

namespace App\Domain\Slate\Services;

/**
 * The Slate's fixed lists (config/prodmee/slate.php; P2-01, P1 = A, C7): stages in board order,
 * built-in formats and genres, budget bands, origins a person may choose, and the checklist.
 * Labels for Sícala come from lang/<locale>/slate.php; the web has its own translation keys.
 */
final class SlateLists
{
    /** @return list<string> */
    public function stages(): array
    {
        return $this->list('stages');
    }

    /** @return list<string> */
    public function formats(): array
    {
        return $this->list('formats');
    }

    /** @return list<string> */
    public function genres(): array
    {
        return $this->list('genres');
    }

    /** @return list<string> */
    public function budgetTiers(): array
    {
        return $this->list('budget_tiers');
    }

    /** @return list<string> the origins a person may choose (`content` is phase 4's) */
    public function origins(): array
    {
        return $this->list('origins');
    }

    /** @return array<string, list<string>> phase => item keys */
    public function checklist(): array
    {
        /** @var array<string, list<string>> $phases */
        $phases = config('prodmee.slate.checklist');

        return $phases;
    }

    /** @return list<string> */
    public function checklistKeys(): array
    {
        return array_merge(...array_values($this->checklist()));
    }

    public function limit(string $name): int
    {
        $value = config("prodmee.slate.$name");

        return is_int($value) ? $value : 0;
    }

    /**
     * A built-in item's label in a language (`stage`, `format`, `genre`, `checklist`), for Sícala.
     */
    public function label(string $kind, string $code, ?string $locale = null): string
    {
        $label = __("slate.$kind.$code", [], $locale);

        return is_string($label) ? $label : $code;
    }

    /**
     * Every built-in label of a kind in every active language, lower-cased (a company option may
     * not repeat one, addendum A2).
     *
     * @return list<string>
     */
    public function builtInLabels(string $kind): array
    {
        $codes = $kind === 'format' ? $this->formats() : $this->genres();
        $labels = [];
        foreach (['en', 'es'] as $locale) {
            foreach ($codes as $code) {
                $labels[] = mb_strtolower($this->label($kind, $code, $locale));
            }
        }

        return array_values(array_unique($labels));
    }

    /** @return list<string> */
    private function list(string $key): array
    {
        /** @var list<string> $values */
        $values = config("prodmee.slate.$key");

        return $values;
    }
}
