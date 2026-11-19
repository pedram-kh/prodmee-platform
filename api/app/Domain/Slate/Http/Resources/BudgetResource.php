<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project's budget plan (P2-05): the currency and its exponent (minor-unit digits), the totals,
 * the departments with their lines, totals and linked pre-production costs, and whether the person
 * may edit. Amounts are integers in minor units; the server summed them.
 *
 * @property-read BudgetView $resource
 */
final class BudgetResource extends JsonResource
{
    /** @return array{currency: string|null, exponent: int, budgetMinor: int, spentMinor: int, categories: list<array{id: string, name: string, linkedList: string|null, budgetMinor: int, spentMinor: int, linkedMinor: int|null, items: list<array{id: string, label: string, budgetMinor: int, spentMinor: int}>}>, can: array{edit: bool}} */
    public function toArray(Request $request): array
    {
        return $this->resource->plan + ['can' => ['edit' => $this->resource->canEdit]];
    }
}
