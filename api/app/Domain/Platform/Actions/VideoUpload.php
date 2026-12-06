<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadNotVideo;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\FileCollection;
use App\Domain\Platform\Services\FileCollections;
use App\Domain\Platform\Services\StorageQuota;
use App\Domain\Platform\Services\UserStorageQuota;
use App\Domain\Platform\Services\VideoTicket;
use App\Domain\Platform\Storage\ObjectStore;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Str;
use Throwable;

/**
 * A video uploaded in parts (P2-05, D-B6, CQ1 = A). Four steps, each by the person who started it:
 * 1. start: the rate limit and the storage quota (refused before anything is signed), a pending file
 *    row at its declared size, and a multipart upload straight to the file's `original` key (no copy);
 * 2. part URLs, signed in batches; the browser PUTs each part and keeps its ETag;
 * 3. the parts already received (to resume);
 * 4. complete: storage joins the parts; the size must be the declared one or less and within the
 *    5 GB cap; the first 64 KiB must start an ISO base media file with an allowed brand (MP4, MOV).
 *    Then the file is ready at once: no worker reads gigabytes, nothing is decoded or transcoded.
 *    A refusal deletes the object and tells the owning domain (onRejected).
 *
 * P4: a user-owned collection (a writer's story materials) takes videos too: the file is the
 * person's own (`user_files`) and counts against their own cap (UserStorageQuota).
 */
final class VideoUpload
{
    public function __construct(
        private readonly ObjectStore $store,
        private readonly UploadLimits $limits,
        private readonly CurrentCompany $current,
        private readonly StorageQuota $quota,
        private readonly FileCollections $collections,
        private readonly UserStorageQuota $userQuota,
    ) {}

    public function start(FileCollection $collection, string $type, int $bytes, string $actorId, ?string $originalName): VideoTicket
    {
        if (! in_array($type, self::types(), true) || ! in_array($type, $collection->types, true) || (! $collection->ownedByCompany() && ! UserStorageQuota::applies($collection))) {
            throw new UploadWrongType;
        }
        if ($bytes > $collection->maxBytesFor($type)) {
            throw new UploadTooLarge;
        }
        $this->limits->hit($collection->name, $actorId);
        $collection->ownedByCompany() ? $this->quota->ensureRoom($bytes) : $this->userQuota->ensureRoom($actorId, $bytes);

        $partBytes = config('prodmee.files.video.part_bytes');
        assert(is_int($partBytes) && $partBytes > 0);
        $id = (string) Str::uuid7();
        $attributes = [
            'collection' => $collection->name,
            'declared_type' => $type,
            'declared_bytes' => $bytes,
            'uploaded_by' => $actorId,
        ];
        $file = $collection->ownedByCompany()
            ? new CompanyFile($attributes + ['s3_key' => CompanyFile::baseKey('company', $this->current->require(), $id)])
            : new UserFile($attributes + ['user_id' => $actorId, 's3_key' => UserFile::baseKey('user', $actorId, $id)]);
        $file->id = $id;
        $file->original_name = RequestUpload::cleanName($originalName);
        $uploadId = $this->store->createMultipart($file->originalKey(), $type);
        $file->meta = ['multipart' => ['upload_id' => $uploadId, 'part_bytes' => $partBytes]];
        $file->save();

        return new VideoTicket($id, $partBytes, max(1, (int) ceil($bytes / $partBytes)));
    }

    /**
     * Presigned PUTs for parts $from to $to (at most `part_batch` at a time, never past the last part).
     *
     * @return list<array{partNumber: int, url: string}>
     */
    public function partUrls(FileCollection $collection, string $fileId, string $actorId, int $from, int $to): array
    {
        [$file, $uploadId, $partBytes] = $this->pending($collection, $fileId, $actorId);
        $batch = config('prodmee.files.video.part_batch');
        $ttl = config('prodmee.files.upload_ttl_seconds');
        assert(is_int($batch) && is_int($ttl));
        $last = max(1, (int) ceil($file->declared_bytes / $partBytes));
        $to = min($to, $last, $from + $batch - 1);
        $urls = [];
        for ($n = max(1, $from); $n <= $to; $n++) {
            $urls[] = ['partNumber' => $n, 'url' => $this->store->partUrl($file->originalKey(), $uploadId, $n, $ttl)];
        }

        return $urls;
    }

    /** @return list<array{partNumber: int, etag: string, size: int}> */
    public function parts(FileCollection $collection, string $fileId, string $actorId): array
    {
        [$file, $uploadId] = $this->pending($collection, $fileId, $actorId);

        return $this->store->listParts($file->originalKey(), $uploadId);
    }

    /** @param  list<array{partNumber: int, etag: string}>  $parts */
    public function complete(FileCollection $collection, string $fileId, string $actorId, array $parts): CompanyFile|UserFile
    {
        [$file, $uploadId] = $this->pending($collection, $fileId, $actorId);
        usort($parts, fn (array $a, array $b) => $a['partNumber'] <=> $b['partNumber']);
        try {
            $this->store->completeMultipart($file->originalKey(), $uploadId, $parts);
        } catch (Throwable) {
            // Parts missing or an ETag wrong: the upload stays open to resume (or for files:prune).
            throw new UploadMissing;
        }

        $head = $this->store->head($file->originalKey());
        if ($head === null) {
            $this->reject($file, RejectionReason::Missing);
            throw new UploadMissing;
        }
        if ($head['size'] > $file->declared_bytes || $head['size'] > $collection->maxBytesFor($file->declared_type)) {
            $this->reject($file, RejectionReason::TooLarge);
            throw new UploadTooLarge;
        }
        $length = config('prodmee.files.video.head_bytes');
        assert(is_int($length));
        if (! self::isVideo($this->store->firstBytes($file->originalKey(), $length))) {
            $this->reject($file, RejectionReason::WrongType);
            throw new UploadNotVideo;
        }

        $claimed = FileRows::query($collection)->whereKey($file->id)->where('status', FileStatus::Pending->value)->update([
            'status' => FileStatus::Ready->value,
            'mime_type' => $file->declared_type,
            'size_bytes' => $head['size'],
            'meta' => json_encode(['original' => true, 'video' => true]),
            'processed_at' => now(),
        ]);
        if ($claimed !== 1) {
            throw new UploadNotPending;
        }

        return $file->refresh();
    }

    /**
     * An ISO base media file (MP4, MOV): a box of `ftyp` at byte 4 whose major brand, or a compatible
     * brand, is allowed. Read from the first bytes only; nothing is decoded.
     */
    public static function isVideo(string $head): bool
    {
        if (strlen($head) < 16 || substr($head, 4, 4) !== 'ftyp') {
            return false;
        }
        /** @var list<string> $brands */
        $brands = config('prodmee.files.video.brands');
        $size = unpack('N', substr($head, 0, 4));
        $boxEnd = min(strlen($head), is_array($size) && is_int($size[1] ?? null) ? max(16, $size[1]) : 16);
        $declared = [substr($head, 8, 4)];
        for ($at = 16; $at + 4 <= $boxEnd; $at += 4) {
            $declared[] = substr($head, $at, 4);
        }

        return array_intersect($declared, $brands) !== [];
    }

    /** @return list<string> */
    public static function types(): array
    {
        /** @var list<string> $types */
        $types = config('prodmee.files.video.types');

        return $types;
    }

    /** @return array{0: CompanyFile|UserFile, 1: string, 2: int} */
    private function pending(FileCollection $collection, string $fileId, string $actorId): array
    {
        $file = FileRows::query($collection)->whereKey($fileId)->where('collection', $collection->name)->where('uploaded_by', $actorId)->first();
        if (! $file instanceof CompanyFile && ! $file instanceof UserFile) {
            throw new UploadNotFound;
        }
        $multipart = $file->meta['multipart'] ?? null;
        if ($file->status !== FileStatus::Pending || ! is_array($multipart) || ! is_string($multipart['upload_id'] ?? null) || ! is_int($multipart['part_bytes'] ?? null)) {
            throw new UploadNotPending;
        }

        return [$file, $multipart['upload_id'], $multipart['part_bytes']];
    }

    private function reject(CompanyFile|UserFile $file, RejectionReason $reason): void
    {
        $file->forceFill(['status' => FileStatus::Rejected, 'rejection_reason' => $reason])->save();
        try {
            $this->store->delete($file->originalKey());
        } catch (Throwable) {
            // files:prune removes any leftover (C2).
        }
        $this->collections->rejected($file->collection, $file->id);
    }
}
