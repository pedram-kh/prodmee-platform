<?php

namespace App\Domain\Slate\Http\Resources;

/** What reading the documents auto-fill would read costs (P2-06 C-S4, QC10 = A); typed for the schema. */
final readonly class AutofillCostView
{
    /** @param  list<array{id: string, name: string, reason: string}>  $notRead */
    public function __construct(
        public bool $large,
        public int $pages,
        public int $chars,
        public int $firstMicros,
        public int $cachedMicros,
        public string $currency,
        public array $notRead,
    ) {}

    /** @param  array{large: bool, pages: int, chars: int, firstMicros: int, cachedMicros: int, currency: string, notRead: list<array{id: string, name: string, reason: string}>}  $e */
    public static function of(array $e): self
    {
        return new self($e['large'], $e['pages'], $e['chars'], $e['firstMicros'], $e['cachedMicros'], $e['currency'], $e['notRead']);
    }
}
