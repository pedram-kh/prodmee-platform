<?php

namespace App\Domain\Slate\Http\Resources;

/**
 * A project's pre-production lists for their resource (P2-05): the items, the currency of their costs,
 * and what the person may do. Costs are left out for an audience that never sees money (an external).
 */
final readonly class PreproView
{
    /** @param  list<array{id: string, list: string, name: string, detail: string|null, costMinor: int|null, can: array{remove: bool}}>  $items */
    public function __construct(
        public array $items,
        public ?string $currency,
        public int $exponent,
        public bool $seesCosts,
        public bool $canEdit,
        public bool $canSetCost,
    ) {}
}
