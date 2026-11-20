<?php

namespace App\Domain\Slate\Http\Resources;

/** A scanned PDF's transcription (P2-06 C-S4); typed for the API's schema. */
final readonly class TranscriptionView
{
    /** `reason` and `status`: the codes TranscriptionResource lists. */
    public function __construct(
        public int $pages,
        public int $micros,
        public string $currency,
        public ?int $remainingMicros,
        public ?string $reason,
        public ?string $status,
    ) {}
}
