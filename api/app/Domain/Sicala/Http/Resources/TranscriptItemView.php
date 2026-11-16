<?php

namespace App\Domain\Sicala\Http\Resources;

/** One item of a conversation as the panel shows it (P1-06, C7). */
final readonly class TranscriptItemView
{
    /**
     * @param  list<TranscriptRunView>  $toolRuns
     * @param  list<array{id: string, name: string}>  $documents  documents the person attached (P2-03)
     */
    public function __construct(
        public string $id,
        public string $role,
        public string $text,
        public string $createdAt,
        public array $toolRuns,
        public array $documents = [],
    ) {}
}
