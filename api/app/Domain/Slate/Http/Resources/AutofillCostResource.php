<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Sicala\Services\CostDisplay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What reading the documents auto-fill would read costs (P2-06 C-S4, QC10 = A): `large` when over 30 pages or 50,000
 * characters, the first message's and each next one's cost in USD millionths, and the documents
 * that would not be read (a scanned or password-protected PDF).
 *
 * @property-read AutofillCostView $resource
 */
final class AutofillCostResource extends JsonResource
{
    /** @return array{large: bool, pages: int, chars: int, firstMicros?: int, cachedMicros?: int, currency?: string, percentOfAllowance: int|null, notRead: list<array{id: string, name: string, reason: string}>} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        $costs = app(CostDisplay::class);

        // CH-007 F7: the amounts only while the company's costs are shown; always the share of this
        // month's allowance the first message would use (null with the company's own key).
        return $costs->strip([
            'large' => $v->large,
            'pages' => $v->pages,
            'chars' => $v->chars,
            'firstMicros' => $v->firstMicros,
            'cachedMicros' => $v->cachedMicros,
            'currency' => $v->currency,
            'percentOfAllowance' => $costs->percentOfAllowanceFor($request, $v->firstMicros),
            'notRead' => $v->notRead,
        ], $costs->shownFor($request));
    }
}
