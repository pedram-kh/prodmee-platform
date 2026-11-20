<?php

namespace App\Domain\Slate\Http\Resources;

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
    /** @return array{pages: int, micros: int, currency: string, remainingMicros: int|null, reason: 'not_scanned'|'not_readable'|'too_many_pages'|'running'|'not_configured'|'over_cap'|null, status: 'running'|'paused'|'failed'|'done'|null} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        /** @var 'not_scanned'|'not_readable'|'too_many_pages'|'running'|'not_configured'|'over_cap'|null $reason */
        $reason = $v->reason;
        /** @var 'running'|'paused'|'failed'|'done'|null $status */
        $status = $v->status;

        return ['pages' => $v->pages, 'micros' => $v->micros, 'currency' => $v->currency, 'remainingMicros' => $v->remainingMicros, 'reason' => $reason, 'status' => $status];
    }
}
