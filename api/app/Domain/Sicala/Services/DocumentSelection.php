<?php

namespace App\Domain\Sicala\Services;

/**
 * What DocumentBlocks built (P2-03 C1): the content blocks, the ids sent, and each document not sent
 * with its reason (`too_large`, `too_many_pages`, `over_turn_budget`, `not_readable` (a type never
 * sent: Keynote, an encrypted PDF), `unreadable` (its text could not be read, W1), `no_access`, `removed`), so the person can be told.
 */
final readonly class DocumentSelection
{
    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<string>  $sent
     * @param  list<array{id: string, name: string, reason: string}>  $skipped
     * @param  array<string, list<array<string, mixed>>>  $byDocument  each sent document's blocks
     */
    public function __construct(
        public array $blocks,
        public array $sent,
        public array $skipped,
        public array $byDocument = [],
    ) {}
}
