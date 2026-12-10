<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Documents\FileSource;
use App\Domain\Platform\Documents\PdfReader;
use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Jobs\ProcessCompanyFile;
use App\Domain\Platform\Jobs\RenderDocumentPages;
use App\Domain\Platform\Jobs\RenderPageAsImage;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Storage\ObjectStore;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Str;

/**
 * A PDF's pages as pictures (P2-06 C-S6, QC6 = C, DC-10 = A), rendered by the worker with pdftoppm:
 * thumbnails of its first 24 pages (on demand, kept as `<key>/page-N.jpg`), and one page as a new
 * image of another collection (a project's cover), which then goes through the image pipeline
 * (decoded, re-encoded, variants) as an upload would. In the current (the file's) company.
 */
final class DocumentPages
{
    public const THUMBNAILS = 24;

    public const COVER_SIDE = 1600;

    public function __construct(
        private readonly ObjectStore $store,
        private readonly PdfReader $pdfs,
        private readonly CurrentCompany $current,
        private readonly StorageQuota $quota,
        private readonly FileCollections $collections,
    ) {}

    /**
     * The thumbnails (URLs valid 15 minutes) when rendered; `rendering` while the worker works;
     * `unavailable` for a PDF that cannot be read. Asks the worker to render them the first time.
     *
     * @return array{status: 'ready'|'rendering'|'unavailable', pages: list<array{page: int, url: string}>}
     */
    public function thumbnails(DocumentFacts $document): array
    {
        $file = CompanyFile::query()->findOrFail($document->id);
        $meta = $file->meta ?? [];
        if ($document->mimeType !== 'application/pdf' || ! $document->ready() || in_array($document->pdf, ['protected', 'unreadable'], true)) {
            return ['status' => 'unavailable', 'pages' => []];
        }
        $count = $meta['thumbs'] ?? null;
        // LEGACY-02 A5 (TD-118): no page could be drawn (a PDF too large for the limits): say so,
        // never an empty list. The file itself opens and downloads.
        if ($count === 0) {
            return ['status' => 'unavailable', 'pages' => []];
        }
        if (is_int($count)) {
            $now = now()->getTimestamp();
            $ttl = 900;
            $pages = [];
            for ($n = 1; $n <= $count; $n++) {
                $pages[] = ['page' => $n, 'url' => $this->store->signedGet($file->pageKey($n), 'image/jpeg', 'inline', $now - ($now % 300), $ttl)];
            }

            return ['status' => 'ready', 'pages' => $pages];
        }
        if (($meta['thumbs_status'] ?? null) !== 'rendering') {
            $file->forceFill(['meta' => ['thumbs_status' => 'rendering'] + $meta])->save();
            RenderDocumentPages::dispatch($file->company_id, $file->id)->afterCommit();
        }

        return ['status' => 'rendering', 'pages' => []];
    }

    /**
     * Ask the worker for page $page of a ready PDF as a new image of $collection (after commit, in
     * the document's company). False when the page is not one of the PDF's.
     *
     * @param  array<string, string>  $context
     */
    public function requestPageAsImage(DocumentFacts $document, int $page, string $collection, string $actorId, array $context): bool
    {
        if ($document->mimeType !== 'application/pdf' || ! $document->ready() || $document->pdf !== 'ok' || $page < 1 || $page > ($document->pages ?? 0)) {
            return false;
        }
        RenderPageAsImage::dispatch($document->companyId, $document->id, $page, $collection, $actorId, $context)->afterCommit();

        return true;
    }

    /** The worker: render and keep the thumbnails. */
    public function render(string $fileId): void
    {
        $file = CompanyFile::query()->find($fileId);
        if ($file === null || $file->status !== FileStatus::Ready) {
            return;
        }
        $pages = is_int($file->meta['pages'] ?? null) ? $file->meta['pages'] : self::THUMBNAILS;
        // LEGACY-01 Q6: the PDF (up to 500 MB) is streamed to disk, never read into memory.
        $images = $this->store->withLocalCopy($file->originalKey(), fn (?FileSource $pdf): array => $pdf === null ? [] : $this->pdfs->thumbnails($pdf, 1, min(self::THUMBNAILS, max(1, $pages))));
        foreach ($images as $n => $jpeg) {
            $this->store->put($file->pageKey($n), $jpeg, 'image/jpeg', 'private, max-age=900');
        }
        $meta = $file->meta ?? [];
        unset($meta['thumbs_status']);
        $file->forceFill(['meta' => ['thumbs' => count($images)] + $meta])->save();
    }

    /**
     * The worker: page $page of a ready PDF as a new image of $collection, processed as an upload is
     * (its ready handler gets $context). Null when the page could not be rendered.
     *
     * @param  array<string, string>  $context
     */
    public function pageAsImage(string $fileId, int $page, string $collection, string $actorId, array $context): ?string
    {
        $source = CompanyFile::query()->find($fileId);
        $jpeg = $source === null ? null : $this->store->withLocalCopy($source->originalKey(), fn (?FileSource $pdf): ?string => $pdf === null ? null : $this->pdfs->page($pdf, $page, self::COVER_SIDE));
        if ($jpeg === null) {
            return null;
        }
        $this->quota->ensureRoom(strlen($jpeg));
        $companyId = $this->current->require();
        $id = (string) Str::uuid7();
        $file = new CompanyFile([
            'collection' => $this->collections->get($collection)->name,
            'declared_type' => 'image/jpeg',
            'declared_bytes' => strlen($jpeg),
            'uploaded_by' => $actorId,
            's3_key' => CompanyFile::baseKey('company', $companyId, $id),
        ]);
        $file->id = $id;
        $file->meta = ['context' => $context];
        $file->status = FileStatus::Processing;
        $file->size_bytes = strlen($jpeg);
        $this->store->put($file->incomingKey(), $jpeg, 'image/jpeg', 'private, no-store');
        $file->save();
        ProcessCompanyFile::dispatch($companyId, $file->id);

        return $file->id;
    }
}
