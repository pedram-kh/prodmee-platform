<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Sicala\Services\CostDisplay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A scanned PDF's transcription (P2-06 C-S4, QC9 = A): its cost in USD millionths, what is left of
 * the month's cap (null with the company's own key), why it cannot start (or null), and its status
 * when one ran (`running`, `paused`, `failed`, `done`).
 *
 * @property-read TranscriptionView $resource
 */
final class TranscriptionResource extends JsonResource
{
    /** @return array{pages: int, micros?: int, currency?: string, remainingMicros?: int|null, percentOfAllowance: int|null, reason: 'not_scanned'|'not_readable'|'too_many_pages'|'running'|'not_configured'|'over_cap'|null, status: 'running'|'paused'|'failed'|'done'|null} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        /** @var 'not_scanned'|'not_readable'|'too_many_pages'|'running'|'not_configured'|'over_cap'|null $reason */
        $reason = $v->reason;
        /** @var 'running'|'paused'|'failed'|'done'|null $status */
        $status = $v->status;

        $costs = app(CostDisplay::class);

        // CH-007 F7: the amounts only while the company's costs are shown; always the share of this
        // month's allowance the transcription would use (null with the company's own key).
        return $costs->strip([
            'pages' => $v->pages,
            'micros' => $v->micros,
            'currency' => $v->currency,
            'remainingMicros' => $v->remainingMicros,
            'percentOfAllowance' => $costs->percentOfAllowanceFor($request, $v->micros),
            'reason' => $reason,
            'status' => $status,
        ], $costs->shownFor($request));
    }
}
