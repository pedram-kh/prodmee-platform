<?php

namespace App\Domain\Platform\Services\Http;

use App\Domain\Platform\Services\UploadState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An upload's status: pending, processing, ready (with image URLs) or rejected (with a reason:
 * missing, too_large, wrong_type, undecodable, too_many_pixels).
 */
final class UploadStateResource extends JsonResource
{
    public function __construct(UploadState $state)
    {
        parent::__construct($state);
    }

    /** @return array{id: string, status: string, reason: string|null, image: array{sm: string, lg: string}|null} */
    public function toArray(Request $request): array
    {
        $state = $this->resource;
        assert($state instanceof UploadState);

        return [
            'id' => $state->id,
            'status' => $state->status,
            'reason' => $state->reason,
            'image' => $state->urls?->toArray(),
        ];
    }
}
