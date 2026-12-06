<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\Exceptions\StorageFull;
use Illuminate\Support\Facades\DB;

/**
 * P4 (P4 = A): a person's own storage for the collections that count (`user_quota_collections`:
 * story materials), a fixed cap (`user_quota_bytes`, 2 GB) until a quota design. Counted as a
 * company's (StorageQuota): ready, processing and pending files (pending at the declared size), and
 * deleted ones until files:prune removes their objects. A new upload past the cap is refused before
 * anything is signed; existing files are never touched.
 */
final class UserStorageQuota
{
    public static function applies(FileCollection $collection): bool
    {
        $counted = config('prodmee.files.user_quota_collections');

        return ! $collection->ownedByCompany() && is_array($counted) && in_array($collection->name, $counted, true);
    }

    public function quotaBytes(): int
    {
        $bytes = config('prodmee.files.user_quota_bytes');
        assert(is_int($bytes));

        return $bytes;
    }

    public function usedBytes(string $userId): int
    {
        /** @var list<string> $counted */
        $counted = config('prodmee.files.user_quota_collections');
        $sum = UserFile::query()->withTrashed()->where('user_id', $userId)->whereIn('collection', $counted)->whereNull('purged_at')
            ->where(fn ($q) => $q->whereIn('status', [FileStatus::Pending->value, FileStatus::Processing->value, FileStatus::Ready->value])->orWhereNotNull('deleted_at'))
            ->sum(DB::raw('coalesce(size_bytes, declared_bytes)'));

        return (int) $sum;
    }

    /** Refuse an upload of $bytes that would pass the cap (422 storage_full). */
    public function ensureRoom(string $userId, int $bytes): void
    {
        if ($this->usedBytes($userId) + $bytes > $this->quotaBytes()) {
            throw new StorageFull;
        }
    }
}
