<?php

namespace App\Domain\Slate\Http\Resources;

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
    /** @return array{large: bool, pages: int, chars: int, firstMicros: int, cachedMicros: int, currency: string, notRead: list<array{id: string, name: string, reason: string}>} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;

        return [
            'large' => $v->large,
            'pages' => $v->pages,
            'chars' => $v->chars,
            'firstMicros' => $v->firstMicros,
            'cachedMicros' => $v->cachedMicros,
            'currency' => $v->currency,
            'notRead' => $v->notRead,
        ];
    }
}
