<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Documents\FileSource;
use App\Domain\Platform\Documents\PdfReader;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Storage\ObjectStore;

/**
 * A scanned PDF's transcription, kept by Platform for Sícala (P2-06 C-S4, QC9 = A, DC-6 = A): the
 * pages of one batch as a PDF for the model, the text so far (`<key>/text.partial`, so a stopped
 * transcription resumes at its next batch), and at the end the whole text as the document's own
 * (`<key>/text`, marked `transcribed: ai`). Rows are read in the current company (the owner's: the
 * worker runs there, tenancy.md P2-06).
 */
final class DocumentTexts
{
    public function __construct(private readonly ObjectStore $store, private readonly PdfReader $pdfs) {}

    /** The pages $from–$to (1-based) of a ready PDF, as a PDF, or null. */
    public function pages(DocumentFacts $document, int $from, int $to): ?string
    {
        if (! $document->ready()) {
            return null;
        }

        // LEGACY-01 Q6: the PDF (up to 500 MB) is streamed to disk, never read into memory.
        return $this->store->withLocalCopy($document->key.'/original', fn (?FileSource $pdf): ?string => $pdf === null ? null : $this->pdfs->pages($pdf, $from, $to));
    }

    public function start(DocumentFacts $document, int $pages): void
    {
        $this->store->delete($document->key.'/text.partial');
        $this->meta($document, ['transcription' => ['status' => 'running', 'done' => 0, 'pages' => $pages]]);
    }

    /** The text of the batch that ends at page $done, added to the text so far. */
    public function append(DocumentFacts $document, string $text, int $done): void
    {
        $sofar = $this->store->get($document->key.'/text.partial') ?? '';
        $this->store->put($document->key.'/text.partial', $sofar.$text, 'text/plain; charset=utf-8', 'private, no-store');
        $pages = $document->transcription['pages'] ?? $document->pages ?? $done;
        $this->meta($document, ['transcription' => ['status' => 'running', 'done' => $done, 'pages' => $pages]]);
    }

    /** `failed` or `paused` (the cap): kept where it stopped, to resume. */
    public function stop(DocumentFacts $document, string $status, int $done): void
    {
        $pages = $document->transcription['pages'] ?? $document->pages ?? $done;
        $this->meta($document, ['transcription' => ['status' => $status, 'done' => $done, 'pages' => $pages]]);
    }

    public function finish(DocumentFacts $document): void
    {
        $text = $this->store->get($document->key.'/text.partial') ?? '';
        $this->store->put($document->key.'/text', $text, 'text/plain; charset=utf-8', 'private, no-store');
        $this->store->delete($document->key.'/text.partial');
        $pages = $document->transcription['pages'] ?? $document->pages ?? 0;
        $this->meta($document, [
            'transcription' => ['status' => 'done', 'done' => $pages, 'pages' => $pages],
            'transcribed' => 'ai', 'text_object' => true, 'text_chars' => mb_strlen($text), 'text' => 'text', 'pages_without_text' => [],
        ]);
    }

    /** @param  array<string, mixed>  $changes */
    private function meta(DocumentFacts $document, array $changes): void
    {
        $file = CompanyFile::query()->findOrFail($document->id);
        $file->forceFill(['meta' => $changes + ($file->meta ?? [])])->save();
    }
}
