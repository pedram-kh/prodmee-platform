<?php

namespace App\Domain\Sicala\Services;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;

/**
 * Turns documents into Messages API content blocks within the budget (P2-03 C1, C5). Documents are
 * taken in the order given. PDFs become `document` blocks, images `image` blocks; CSV, Word,
 * PowerPoint and Excel files text blocks (walk fix W1, R1). Each document is preceded by a text block
 * naming it as attached material (C5): "Attached document: <title>". Keynote is never sent.
 *
 * Budgets (config `prodmee.sicala.documents`): a number of documents (`$maxBlocks`: five a Sícala
 * turn, three an auto-fill run); the turn's bytes, PDF pages and text characters; an image's bytes
 * and sides; a PDF's pages. A document that would cross one is skipped, never cut, and the next is
 * tried, with its own reason (re-walk fix X2: the count is `over_block_limit`, the size budgets
 * `over_turn_budget`). One exception (re-walk fix X4): a text document longer than
 * `text_max_chars` is sent up to that many characters, after a line saying it was cut ("the first N
 * of M characters"), and listed in `cut`. A file whose text could not be read is `unreadable`.
 *
 * P2-06 C-S4 (D-C4, DC-5, DC-8, DC-11): a PDF read by the worker goes by its route. With text
 * (`text`, `mixed`, or transcribed by AI) it is a text block of its whole text, past 120 pages, a
 * mixed one naming the pages without text and a transcribed one saying so; the Pitch deck (and any
 * PDF read before P2-06 or without poppler) keeps the page-with-pictures route; a scanned one is
 * `scanned` (not read; it can be transcribed); a password-protected one `protected` (C7).
 */
final class DocumentBlocks
{
    public function __construct(private readonly Files $files) {}

    /**
     * @param  list<array{id: string, title: string, file: DocumentFacts, collection?: string}>  $documents
     */
    public function build(array $documents, int $maxBlocks): DocumentSelection
    {
        $limits = config('prodmee.sicala.documents');
        assert(is_array($limits));
        $int = fn (string $k): int => is_int($limits[$k] ?? null) ? $limits[$k] : 0;

        $blocks = [];
        $byDocument = [];
        $sent = [];
        $skipped = [];
        $cut = [];
        $bytes = 0;
        $pages = 0;
        $chars = 0;
        foreach ($documents as $doc) {
            $file = $doc['file'];
            $reason = self::refusal($file);
            if ($reason !== null) {
                $skipped[] = self::skip($doc, $reason);

                continue;
            }
            $size = $file->sizeBytes ?? 0;
            $kind = self::kind($file->mimeType);
            if ($kind === 'pdf') {
                $route = self::pdfRoute($file, $doc['collection'] ?? null);
                if ($route !== 'pages' && $route !== 'text') {
                    $skipped[] = self::skip($doc, $route);

                    continue;
                }
                if ($route === 'text') {
                    // Read as text: no page budget, and its text counts, not its bytes.
                    $kind = 'pdf_text';
                    $size = 0;
                }
            }
            if ($kind === 'image' && ($size > $int('image_max_bytes') || max($file->width ?? 0, $file->height ?? 0) > $int('image_max_side'))) {
                $skipped[] = self::skip($doc, 'too_large');

                continue;
            }
            $docPages = $kind === 'pdf' ? ($file->pages ?? $int('unknown_pages')) : 0;
            if ($docPages > $int('max_pages')) {
                $skipped[] = self::skip($doc, 'too_many_pages', $docPages, $int('max_pages'));

                continue;
            }
            if (count($sent) >= $maxBlocks) {
                $skipped[] = self::skip($doc, 'over_block_limit');

                continue;
            }
            if ($bytes + $size > $int('max_bytes') || $pages + $docPages > $int('max_pages')) {
                $skipped[] = self::skip($doc, 'over_turn_budget');

                continue;
            }
            $built = $this->block($file, $kind, $int('text_max_chars'));
            if (is_string($built)) {
                $skipped[] = self::skip($doc, $built);

                continue;
            }
            if ($chars + $built['chars'] > $int('turn_text_chars')) {
                $skipped[] = self::skip($doc, 'over_turn_budget');

                continue;
            }
            $pair = [['type' => 'text', 'text' => 'Attached document: '.$doc['title']], $built['block']];
            array_push($blocks, ...$pair);
            $byDocument[$doc['id']] = $pair;
            $sent[] = $doc['id'];
            $bytes += $size;
            $pages += $docPages;
            $chars += $built['chars'];
            if ($built['total'] > $built['chars']) {
                $cut[] = ['id' => $doc['id'], 'name' => $doc['title'], 'sent' => $built['chars'], 'total' => $built['total']];
            }
        }

        return new DocumentSelection($blocks, $sent, $skipped, $byDocument, $cut);
    }

    /**
     * @param  array{id: string, title: string, file: DocumentFacts}  $doc
     * @return array{id: string, name: string, reason: string, pages?: int, limit?: int}
     */
    private static function skip(array $doc, string $reason, ?int $pages = null, ?int $limit = null): array
    {
        $skip = ['id' => $doc['id'], 'name' => $doc['title'], 'reason' => $reason];

        return $pages !== null && $limit !== null ? $skip + ['pages' => $pages, 'limit' => $limit] : $skip;
    }

    /**
     * How a PDF is read (P2-06): `pages`, `text`, or why it is not read.
     */
    public static function pdfRoute(DocumentFacts $file, ?string $collection): string
    {
        return match (true) {
            $file->pdf === 'protected' => 'protected',
            $file->pdf === 'unreadable' => 'unreadable',
            $collection === 'pitch_deck' => 'pages',
            // A scanned PDF keeps its few characters of text too: it is read once transcribed.
            $file->transcribed && $file->hasText => 'text',
            $file->reading === 'scanned' => 'scanned',
            $file->hasText => 'text',
            default => 'pages',
        };
    }

    /** Why a document is never sent, or null. */
    private static function refusal(DocumentFacts $file): ?string
    {
        if (! $file->ready()) {
            return 'not_readable';
        }
        $kind = self::kind($file->mimeType);
        if ($kind === 'pdf' && $file->pdf === 'protected') {
            return 'protected';
        }
        if ($kind === null || ($kind === 'pdf' && $file->encrypted)) {
            return 'not_readable';
        }

        return null;
    }

    private static function kind(string $mime): ?string
    {
        return match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg', 'image/png', 'image/webp' => 'image',
            'text/csv',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'text',
            default => null,
        };
    }

    /**
     * The block, its text's length (0 for a PDF or an image) and the whole document's, or why it
     * cannot be sent.
     *
     * @return array{block: array<string, mixed>, chars: int, total: int}|string
     */
    private function block(DocumentFacts $file, ?string $kind, int $maxChars): array|string
    {
        if ($kind === 'text' || $kind === 'pdf_text') {
            $text = $this->files->documentText($file, $maxChars);
            if ($text === null) {
                return 'removed';
            }
            if ($text === false || trim($text->text) === '') {
                return 'unreadable';
            }
            $sent = $text->chars();
            $notes = [];
            if ($kind === 'pdf_text' && $file->transcribed) {
                $notes[] = '[This text was transcribed by AI from a scanned PDF. It may contain mistakes.]';
            }
            if ($kind === 'pdf_text' && $file->reading === 'mixed' && $file->pagesWithoutText !== []) {
                $notes[] = '[Pages '.implode(', ', $file->pagesWithoutText).' have no text layer (scanned) and were not read. The person can have the document transcribed on the project\'s documents.]';
            }
            if ($text->cut()) {
                $notes[] = '[Only the first '.number_format($sent).' characters of '.number_format($text->totalChars).' are attached: the document is longer than Sícala reads at once. Say so if the answer may depend on the rest.]';
            }
            $body = $notes === [] ? $text->text : implode("\n", $notes)."\n\n".$text->text;

            return ['block' => ['type' => 'text', 'text' => $body], 'chars' => $sent, 'total' => $text->totalChars];
        }
        $bytes = $this->files->documentBytes($file);
        if ($bytes === null) {
            return 'removed';
        }
        $source = ['type' => 'base64', 'media_type' => $file->mimeType, 'data' => base64_encode($bytes)];

        return ['block' => $kind === 'pdf' ? ['type' => 'document', 'source' => $source] : ['type' => 'image', 'source' => $source], 'chars' => 0, 'total' => 0];
    }
}
