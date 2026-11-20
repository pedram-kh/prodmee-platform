<?php

namespace App\Domain\Sicala\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A tool run Sícala made or proposed (P1-06, D4): its status and, for a change, the exact summary
 * the confirmation card shows (C2).
 *
 * @property-read TranscriptRunView $resource
 */
final class ToolRunResource extends JsonResource
{
    /** @return array{id: string, tool: string, risk: 'read'|'write', status: 'proposed'|'confirmed'|'executed'|'rejected'|'failed', reason: string|null, error: string|null, summary: object, link: array{route: string, params: array<string, string>, label: string}|null} */
    public function toArray(Request $request): array
    {
        $run = $this->resource;
        /** @var 'read'|'write' $risk */
        $risk = $run->risk;
        /** @var 'proposed'|'confirmed'|'executed'|'rejected'|'failed' $status */
        $status = $run->status;

        return [
            'id' => $run->id,
            'tool' => $run->tool,
            'risk' => $risk,
            'status' => $status,
            'reason' => $run->reason,
            'error' => $run->error,
            /** @var array<string, string> */
            'summary' => (object) $run->summary,
            // P2-06 (DC-9): a page an executed open_page offered, as the stream's `link`.
            'link' => $run->link,
        ];
    }
}
