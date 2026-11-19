<?php

namespace App\Domain\Slate\Http\Resources;

/**
 * A budget plan for its resource (P2-05): what Budgets::view() read, and whether the person may edit.
 */
final readonly class BudgetView
{
    /**
     * @param  array{currency: string|null, exponent: int, budgetMinor: int, spentMinor: int, categories: list<array{id: string, name: string, linkedList: string|null, budgetMinor: int, spentMinor: int, linkedMinor: int|null, items: list<array{id: string, label: string, budgetMinor: int, spentMinor: int}>}>}  $plan
     */
    public function __construct(public array $plan, public bool $canEdit) {}
}
