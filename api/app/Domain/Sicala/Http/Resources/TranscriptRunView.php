<?php

namespace App\Domain\Sicala\Http\Resources;

/** A tool run as the panel shows it (P1-06). */
final readonly class TranscriptRunView
{
    /**
     * @param  array<string, string>  $summary
     * @param  array{route: string, params: array<string, string>, label: string}|null  $link  P2-06 (DC-9): a page an executed open_page offered
     */
    public function __construct(
        public string $id,
        public string $tool,
        public string $risk,
        public string $status,
        public ?string $reason,
        public ?string $error,
        public array $summary,
        public ?array $link = null,
    ) {}
}
