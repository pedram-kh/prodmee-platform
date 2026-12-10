<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Jobs\ProcessCompanyFile;
use App\Domain\Platform\Jobs\ProcessUserFile;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\FileCollection;
use App\Domain\Platform\Services\FileCollections;
use App\Domain\Platform\Storage\ObjectStore;
use Throwable;

/**
 * Step 3 of an upload (P1-04): only the person who asked, only while pending. The object must
 * exist, be within the size declared (itself within the collection's maximum), and its first bytes
 * must be the declared format: the stored Content-Type is only the uploader's claim
 * (inventory I4, premise 2). Then the worker processes it. P2-03 (D3): documents too — PDF, the ZIP
 * packages (DOCX, XLSX, PPTX, Keynote) and CSV (no NUL and valid UTF-8 in its first 4 KB); the
 * worker then checks the whole file.
 */
final class ConfirmUpload
{
    /** Magic numbers of the allowed formats. */
    private const MAGIC = [
        'image/jpeg' => ["\xFF\xD8\xFF", 0],
        'image/png' => ["\x89PNG\r\n\x1A\n", 0],
        'image/webp' => ['WEBP', 8],
        'application/pdf' => ['%PDF-', 0],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ["PK\x03\x04", 0],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ["PK\x03\x04", 0],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ["PK\x03\x04", 0],
        'application/vnd.apple.keynote' => ["PK\x03\x04", 0],
    ];

    /** CSV has no magic number: its first bytes must be text (P2-03). */
    private const TEXT_PREFIX_BYTES = 4096;

    public function __construct(private readonly ObjectStore $store, private readonly FileCollections $collections) {}

    public function __invoke(FileCollection $collection, string $uploadId, string $actorId): UserFile|CompanyFile
    {
        $file = FileRows::query($collection)
            ->whereKey($uploadId)
            ->where('collection', $collection->name)
            ->where('uploaded_by', $actorId)
            ->first();
        if (! $file instanceof UserFile && ! $file instanceof CompanyFile) {
            throw new UploadNotFound;
        }
        if ($file->status !== FileStatus::Pending) {
            throw new UploadNotPending;
        }

        $head = $this->store->head($file->incomingKey());
        if ($head === null) {
            $this->reject($file, RejectionReason::Missing);
            throw new UploadMissing;
        }
        if ($head['size'] > $file->declared_bytes || $head['size'] > $collection->maxBytesFor($file->declared_type)) {
            $this->reject($file, RejectionReason::TooLarge);
            throw new UploadTooLarge;
        }
        if (! $this->matchesDeclaredType($file)) {
            $this->reject($file, RejectionReason::WrongType);
            throw new UploadWrongType;
        }

        $claimed = FileRows::query($collection)->whereKey($file->id)->where('status', FileStatus::Pending->value)
            ->update(['status' => FileStatus::Processing->value, 'size_bytes' => $head['size']]);
        if ($claimed !== 1) {
            throw new UploadNotPending;
        }

        // After the commit (P2-03): the job sees the claimed row, and a partner's confirm (setter S7,
        // inside PartnerWrite's transaction) never runs the job inside S7, which refuses runAs.
        $file instanceof CompanyFile
            ? ProcessCompanyFile::dispatch($file->company_id, $file->id)->afterCommit()
            : ProcessUserFile::dispatch($file->id)->afterCommit();

        return $file->refresh();
    }

    /** The object's first bytes are its declared format (also used by `legacy:files-copy`, LEGACY-02). */
    public function matchesDeclaredType(UserFile|CompanyFile $file): bool
    {
        if ($file->declared_type === 'text/csv') {
            $head = $this->store->firstBytes($file->incomingKey(), self::TEXT_PREFIX_BYTES);
            // A multi-byte character may be cut at the end of the prefix: drop up to three bytes.
            $valid = false;
            for ($cut = 0; $cut <= 3 && ! $valid; $cut++) {
                $valid = mb_check_encoding(substr($head, 0, strlen($head) - $cut), 'UTF-8');
            }

            return $head !== '' && ! str_contains($head, "\0") && $valid;
        }
        [$magic, $offset] = self::MAGIC[$file->declared_type] ?? [null, 0];
        if ($magic === null) {
            return false;
        }
        $head = $this->store->firstBytes($file->incomingKey(), 16);
        if ($file->declared_type === 'image/webp' && ! str_starts_with($head, 'RIFF')) {
            return false;
        }

        return substr($head, $offset, strlen($magic)) === $magic;
    }

    /** Mark the upload rejected and remove its incoming object (also used by `legacy:files-copy`). */
    public function reject(UserFile|CompanyFile $file, RejectionReason $reason): void
    {
        $file->forceFill(['status' => FileStatus::Rejected, 'rejection_reason' => $reason])->save();
        try {
            $this->store->delete($file->incomingKey());
        } catch (Throwable) {
            // files:prune removes any leftover (C2).
        }
        $this->collections->rejected($file->collection, $file->id);
    }
}
