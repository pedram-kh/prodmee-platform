<?php

namespace App\Domain\Sicala\Http\Resources;

/** A tool run as the panel shows it (P1-06). */
final readonly class TranscriptRunView
{
    /** @param  array<string, string>  $summary */
    public function __construct(
        public string $id,
        public string $tool,
        public string $risk,
        public string $status,
        public ?string $reason,
        public ?string $error,
        public array $summary,
    ) {}
}
