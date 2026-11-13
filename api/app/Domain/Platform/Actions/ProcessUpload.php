<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Images\ImageProcessor;
use App\Domain\Platform\Images\ImageRejected;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\FileCollections;
use App\Domain\Platform\Storage\ObjectStore;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Step 4 of an upload, in the worker (P3 = A): decode, write the WebP variants, delete the
 * original (P5 = A), mark the file ready and hand it to its owning domain.
 */
final class ProcessUpload
{
    public function __construct(
        private readonly ObjectStore $store,
        private readonly ImageProcessor $images,
        private readonly FileCollections $collections,
    ) {}

    public function __invoke(UserFile|CompanyFile $file): void
    {
        if ($file->status !== FileStatus::Processing) {
            return;
        }
        $collection = $this->collections->get($file->collection);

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
            'meta' => ['width' => $result['width'], 'height' => $result['height'], 'variants' => array_keys($result['variants'])],
            'processed_at' => now(),
        ])->save();

        $this->collections->ready($file->collection, $file->id, FileRows::ownerId($file), $file->uploaded_by);
    }

    private function reject(UserFile|CompanyFile $file, RejectionReason $reason): void
    {
        Log::info('files.upload.rejected', ['file_id' => $file->id, 'reason' => $reason->value]);
        $file->forceFill(['status' => FileStatus::Rejected, 'rejection_reason' => $reason])->save();
        $this->deleteIncoming($file);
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
