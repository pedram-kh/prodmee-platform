<?php

namespace App\Domain\Sicala\Services;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;

/**
 * Turns documents into Messages API content blocks within the budget (P2-03 C1, C5). Documents are
 * taken in the order given; one that would cross a budget (blocks, bytes, pages) or is over a
 * per-document limit is skipped, never cut, and the next is tried. Each document is preceded by a
 * text block naming it as attached material (C5): "Attached document: <title>". PDFs become
 * `document` blocks, images `image` blocks; CSV, Word, PowerPoint and Excel files text blocks
 * (walk fix W1, R1). Keynote is never sent. A file whose text could not be read (a limit of
 * OfficeText: size, depth, time, a DTD) is skipped as `unreadable`; it stays stored.
 */
final class DocumentBlocks
{
    public function __construct(private readonly Files $files) {}

    /**
     * @param  list<array{id: string, title: string, file: DocumentFacts}>  $documents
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
        $bytes = 0;
        $pages = 0;
        foreach ($documents as $doc) {
            $file = $doc['file'];
            $reason = self::refusal($file);
            if ($reason !== null) {
                $skipped[] = ['id' => $doc['id'], 'name' => $doc['title'], 'reason' => $reason];

                continue;
            }
            $size = $file->sizeBytes ?? 0;
            $kind = self::kind($file->mimeType);
            if ($kind === 'image' && ($size > $int('image_max_bytes') || max($file->width ?? 0, $file->height ?? 0) > $int('image_max_side'))) {
                $skipped[] = ['id' => $doc['id'], 'name' => $doc['title'], 'reason' => 'too_large'];

                continue;
            }
            $docPages = $kind === 'pdf' ? ($file->pages ?? $int('unknown_pages')) : 0;
            if ($docPages > $int('max_pages')) {
                $skipped[] = ['id' => $doc['id'], 'name' => $doc['title'], 'reason' => 'too_many_pages'];

                continue;
            }
            if (count($sent) >= $maxBlocks || $bytes + $size > $int('max_bytes') || $pages + $docPages > $int('max_pages')) {
                $skipped[] = ['id' => $doc['id'], 'name' => $doc['title'], 'reason' => 'over_turn_budget'];

                continue;
            }
            $block = $this->block($file, $kind, $int('text_max_chars'));
            if (is_string($block)) {
                $skipped[] = ['id' => $doc['id'], 'name' => $doc['title'], 'reason' => $block];

                continue;
            }
            $pair = [['type' => 'text', 'text' => 'Attached document: '.$doc['title']], $block];
            array_push($blocks, ...$pair);
            $byDocument[$doc['id']] = $pair;
            $sent[] = $doc['id'];
            $bytes += $size;
            $pages += $docPages;
        }

        return new DocumentSelection($blocks, $sent, $skipped, $byDocument);
    }

    /** Why a document is never sent, or null. */
    private static function refusal(DocumentFacts $file): ?string
    {
        if (! $file->ready()) {
            return 'not_readable';
        }
        $kind = self::kind($file->mimeType);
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

    /** @return array<string, mixed>|string the block, or why it cannot be sent */
    private function block(DocumentFacts $file, ?string $kind, int $maxChars): array|string
    {
        if ($kind === 'text') {
            $text = $this->files->documentText($file, $maxChars);
            if ($text === null) {
                return 'removed';
            }
            if ($text === false || trim($text) === '') {
                return 'unreadable';
            }
            if (mb_strlen($text, 'UTF-8') > $maxChars) {
                return 'too_large';
            }

            return ['type' => 'text', 'text' => $text];
        }
        $bytes = $this->files->documentBytes($file);
        if ($bytes === null) {
            return 'removed';
        }
        $source = ['type' => 'base64', 'media_type' => $file->mimeType, 'data' => base64_encode($bytes)];

        return $kind === 'pdf' ? ['type' => 'document', 'source' => $source] : ['type' => 'image', 'source' => $source];
    }
}
