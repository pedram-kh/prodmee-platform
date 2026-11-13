<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Actions\ConfirmUpload;
use App\Domain\Platform\Actions\FileRows;
use App\Domain\Platform\Actions\RequestUpload;
use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Storage\ObjectStore;
use Closure;

/**
 * Files, as other domains use them (STANDARDS §5.1). The caller has already authorized the action
 * with its own policy; a company collection works inside the current company only.
 */
final class Files
{
    public function __construct(
        private readonly FileCollections $collections,
        private readonly RequestUpload $request,
        private readonly ConfirmUpload $confirm,
        private readonly ObjectStore $store,
    ) {}

    public function collection(string $name): FileCollection
    {
        return $this->collections->get($name);
    }

    public function requestUpload(string $collection, string $type, int $bytes, string $actorId): UploadTicket
    {
        return ($this->request)($this->collections->get($collection), $type, $bytes, $actorId);
    }

    public function confirmUpload(string $collection, string $uploadId, string $actorId): UploadState
    {
        return $this->state(($this->confirm)($this->collections->get($collection), $uploadId, $actorId));
    }

    /** An upload of the actor's own, for polling. */
    public function uploadState(string $collection, string $uploadId, string $actorId): UploadState
    {
        $file = FileRows::query($this->collections->get($collection))
            ->whereKey($uploadId)->where('collection', $collection)->where('uploaded_by', $actorId)->first();
        if (! $file instanceof UserFile && ! $file instanceof CompanyFile) {
            throw new UploadNotFound;
        }

        return $this->state($file);
    }

    /** The URLs of a ready image, or null (none, not ready, deleted or purged). */
    public function imageUrls(string $collection, ?string $fileId): ?ImageUrls
    {
        return $fileId === null ? null : ($this->imageUrlsMany($collection, [$fileId])[$fileId] ?? null);
    }

    /**
     * One query for many files (lists).
     *
     * @param  list<string>  $fileIds
     * @return array<string, ImageUrls>
     */
    public function imageUrlsMany(string $collection, array $fileIds): array
    {
        if ($fileIds === []) {
            return [];
        }
        $files = FileRows::query($this->collections->get($collection))
            ->whereIn('id', array_values(array_unique($fileIds)))
            ->where('collection', $collection)
            ->where('status', FileStatus::Ready->value)
            ->whereNull('purged_at')
            ->get();

        $urls = [];
        foreach ($files as $file) {
            $urls[$file->id] = $this->urlsFor($file);
        }

        return $urls;
    }

    /**
     * URLs of a file its owner references only once it is ready (a company's logo_file_id), signed
     * from the key convention without reading the file row: lists that span companies (the
     * switcher, X10) never read company_files.
     */
    public function imageUrlsOfReadyFile(string $collection, string $ownerId, string $fileId): ImageUrls
    {
        return $this->urlsForKey(UserFile::baseKey($this->collections->get($collection)->owner, $ownerId, $fileId));
    }

    /** Soft-deletes a file (STANDARDS §2.5); files:prune removes its objects later (C2). */
    public function remove(string $collection, string $fileId): void
    {
        FileRows::query($this->collections->get($collection))->whereKey($fileId)->where('collection', $collection)->first()?->delete();
    }

    /** @param  Closure(string, string, string|null): void  $handler  fn(fileId, ownerId, uploadedBy), called when a file becomes ready */
    public function onReady(string $collection, Closure $handler): void
    {
        $this->collections->onReady($collection, $handler);
    }

    /** @param  Closure(list<string>): list<string>  $check  which of these file ids are still referenced */
    public function referencedBy(string $collection, Closure $check): void
    {
        $this->collections->referencedBy($collection, $check);
    }

    private function state(UserFile|CompanyFile $file): UploadState
    {
        return new UploadState(
            $file->id,
            $file->status->value,
            $file->rejection_reason?->value,
            $file->status === FileStatus::Ready ? $this->urlsFor($file) : null,
        );
    }

    private function urlsFor(UserFile|CompanyFile $file): ImageUrls
    {
        return $this->urlsForKey($file->s3_key);
    }

    private function urlsForKey(string $baseKey): ImageUrls
    {
        $window = config('prodmee.files.url_window_seconds');
        $ttl = config('prodmee.files.url_ttl_seconds');
        assert(is_int($window) && is_int($ttl));
        $start = intdiv(now()->getTimestamp(), $window) * $window;
        $url = fn (string $variant) => $this->store->signedGet($baseKey.'/'.$variant.'.webp', 'image/webp', 'inline', $start, $ttl);

        return new ImageUrls($url('sm'), $url('lg'));
    }
}
