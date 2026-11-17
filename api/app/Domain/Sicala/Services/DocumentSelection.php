<?php

namespace App\Domain\Sicala\Services;

/**
 * What DocumentBlocks built (P2-03 C1): the content blocks, the ids sent, each document not sent with
 * its reason, and each text document sent in part (re-walk fix X4), so the person can be told.
 *
 * Reasons: `over_block_limit` (the documents a turn or a run reads at a time were already taken,
 * X2), `over_turn_budget` (the turn's bytes, pages or text would be exceeded), `too_large` (an image
 * over its own limits), `too_many_pages` (a PDF over the page limit; `pages` and `limit` given, X5),
 * `not_readable` (a type never sent: Keynote, an encrypted PDF), `unreadable` (its text could not be
 * read, W1), `no_access`, `removed`.
 */
final readonly class DocumentSelection
{
    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<string>  $sent
     * @param  list<array{id: string, name: string, reason: string, pages?: int, limit?: int}>  $skipped
     * @param  array<string, list<array<string, mixed>>>  $byDocument  each sent document's blocks
     * @param  list<array{id: string, name: string, sent: int, total: int}>  $cut  text documents sent in part
     */
    public function __construct(
        public array $blocks,
        public array $sent,
        public array $skipped,
        public array $byDocument = [],
        public array $cut = [],
    ) {}
}
