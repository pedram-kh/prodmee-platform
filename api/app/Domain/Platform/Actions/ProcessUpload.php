<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Documents\DocumentChecker;
use App\Domain\Platform\Documents\DocumentRejected;
use App\Domain\Platform\Documents\FileSource;
use App\Domain\Platform\Documents\PdfReader;
use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Images\ImageProcessor;
use App\Domain\Platform\Images\ImageRejected;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\FileCollection;
use App\Domain\Platform\Services\FileCollections;
use App\Domain\Platform\Storage\ObjectStore;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Step 4 of an upload, in the worker (P3 = A): decode, write the WebP variants, delete the
 * original (P5 = A), mark the file ready and hand it to its owning domain.
 *
 * P2-03 (D3, D5, P6 = A): a document is checked from its whole content (DocumentChecker), hashed
 * (SHA-256), and kept as uploaded: copied to `<key>/original`, the incoming object deleted. Its
 * `mime_type` is the checked type. A refusal tells the owning domain (`onRejected`).
 */
final class ProcessUpload
{
    public function __construct(
        private readonly ObjectStore $store,
        private readonly ImageProcessor $images,
        private readonly FileCollections $collections,
        private readonly DocumentChecker $documents,
        private readonly PdfReader $pdfs,
    ) {}

    public function __invoke(UserFile|CompanyFile $file): void
    {
        if ($file->status !== FileStatus::Processing) {
            return;
        }
        $collection = $this->collections->get($file->collection);

        // LEGACY-01 Q6: a document (up to 500 MB) is streamed to a temporary file and checked there,
        // never held in memory; an image (20 MB at most) is decoded in memory as before.
        if ($collection->isDocument()) {
            $this->store->withLocalCopy($file->incomingKey(), function (?FileSource $local) use ($file, $collection): void {
                if ($local === null) {
                    $this->reject($file, RejectionReason::Missing);

                    return;
                }
                $this->document($file, $collection, $local);
            });

            return;
        }

        $bytes = $this->store->get($file->incomingKey());
        if ($bytes === null) {
            $this->reject($file, RejectionReason::Missing);

            return;
        }

        try {
            $quality = config('prodmee.files.webp_quality');
            assert(is_int($quality));
            $result = $this->images->process($bytes, $file->declared_type, $collection, $quality);
        } catch (ImageRejected $e) {
            $this->reject($file, $e->reason);

            return;
        }

        foreach ($result['variants'] as $name => $webp) {
            $this->store->put($file->variantKey($name), $webp, 'image/webp', 'private, max-age=900');
        }
        $this->deleteIncoming($file);

        $file->forceFill([
            'status' => FileStatus::Ready,
            'mime_type' => 'image/webp',
            'meta' => ['width' => $result['width'], 'height' => $result['height'], 'variants' => array_keys($result['variants'])] + self::context($file),
            'processed_at' => now(),
        ])->save();

        $this->collections->ready($file->collection, $file->id, FileRows::ownerId($file), $file->uploaded_by, self::contextOf($file));
    }

    private function document(UserFile|CompanyFile $file, FileCollection $collection, FileSource $bytes): void
    {
        try {
            $meta = $this->documents->check($bytes, $file->declared_type, $collection);
        } catch (DocumentRejected $e) {
            Log::info('files.document.rejected', ['file_id' => $file->id, 'why' => $e->getMessage()]);
            $this->reject($file, $e->reason);

            return;
        }

        // P2-06 C-S3 (D-C4): a PDF's page count, protection and whole text from poppler, in the
        // worker. Where poppler is not installed the checker's own facts stand (logged).
        if ($file->declared_type === 'application/pdf') {
            if ($this->pdfs->available()) {
                $read = $this->pdfs->read($bytes);
                $meta = $read['meta'] + $meta;
                if ($read['text'] !== null) {
                    $this->store->put($file->textKey(), $read['text'], 'text/plain; charset=utf-8', 'private, no-store');
                    $meta['text_object'] = true;
                }
            } else {
                Log::warning('files.pdf.poppler_missing', ['file_id' => $file->id]);
            }
        }

        $this->store->copy($file->incomingKey(), $file->originalKey(), $file->declared_type);
        $this->deleteIncoming($file);

        $file->forceFill([
            'status' => FileStatus::Ready,
            'mime_type' => $file->declared_type,
            'size_bytes' => $bytes->length(),
            'checksum' => (string) hash_file('sha256', $bytes->path()),
            'meta' => ['original' => true] + $meta + self::context($file),
            'processed_at' => now(),
        ])->save();

        $this->collections->ready($file->collection, $file->id, FileRows::ownerId($file), $file->uploaded_by, self::contextOf($file));
    }

    /** @return array{context?: array<string, string>} */
    private static function context(UserFile|CompanyFile $file): array
    {
        $context = self::contextOf($file);

        return $context === [] ? [] : ['context' => $context];
    }

    /** @return array<string, string> */
    private static function contextOf(UserFile|CompanyFile $file): array
    {
        $context = $file->meta['context'] ?? [];

        return is_array($context) ? array_filter($context, fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH) : [];
    }

    private function reject(UserFile|CompanyFile $file, RejectionReason $reason): void
    {
        Log::info('files.upload.rejected', ['file_id' => $file->id, 'reason' => $reason->value]);
        $file->forceFill(['status' => FileStatus::Rejected, 'rejection_reason' => $reason])->save();
        $this->deleteIncoming($file);
        $this->collections->rejected($file->collection, $file->id);
    }

    private function deleteIncoming(UserFile|CompanyFile $file): void
    {
        try {
            $this->store->delete($file->incomingKey());
        } catch (Throwable) {
            // files:prune removes any leftover (C2).
        }
    }
}
