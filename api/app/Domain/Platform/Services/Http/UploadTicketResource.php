<?php

namespace App\Domain\Platform\Services\Http;

use App\Domain\Platform\Services\UploadTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A signed upload form: post `fields` and then the file (as `file`, last) to `url`.
 */
final class UploadTicketResource extends JsonResource
{
    public function __construct(UploadTicket $ticket)
    {
        parent::__construct($ticket);
    }

    /** @return array{id: string, url: string, fields: array<string, string>, maxBytes: int, expiresAt: string} */
    public function toArray(Request $request): array
    {
        $ticket = $this->resource;
        assert($ticket instanceof UploadTicket);

        return [
            'id' => $ticket->id,
            'url' => $ticket->url,
            'fields' => $ticket->fields,
            'maxBytes' => $ticket->maxBytes,
            'expiresAt' => $ticket->expiresAt,
        ];
    }
}
