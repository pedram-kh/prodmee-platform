<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Services\Exceptions\StorageFull;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A company's storage (P2-05, D-B6, C5, TD-059): the quota (the company's own, else the platform
 * default) and what counts against it, read inside the current company only. Counted: ready,
 * processing and pending files (pending at their declared size, CQ2 = A), and deleted files until
 * files:prune removes their objects. A partner's upload under setter S7 is the owner company's file,
 * so it counts against the owner (C5). A new upload that would pass the quota is refused before
 * anything is presigned; existing files are never touched.
 */
final class StorageQuota
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function quotaBytes(): int
    {
        // Resolved here, not injected: Companies needs Files, which needs RequestUpload, which needs this.
        $own = app(Companies::class)->storageQuotaBytes($this->current->require());
        $default = config('prodmee.files.company_quota_bytes');
        assert(is_int($default));

        return $own ?? $default;
    }

    public function usedBytes(): int
    {
        $sum = CompanyFile::query()->withTrashed()->whereNull('purged_at')
            ->where(fn ($q) => $q->whereIn('status', [FileStatus::Pending->value, FileStatus::Processing->value, FileStatus::Ready->value])->orWhereNotNull('deleted_at'))
            ->sum(DB::raw('coalesce(size_bytes, declared_bytes)'));

        return (int) $sum;
    }

    /** Refuse an upload of $bytes that would pass the quota (422 storage_full). */
    public function ensureRoom(int $bytes): void
    {
        if ($this->usedBytes() + $bytes > $this->quotaBytes()) {
            throw new StorageFull;
        }
    }

    /**
     * What deleted files will free and when (C5): bytes by the day files:prune removes them
     * (deletion day + the retention days).
     *
     * @return list<array{on: string, bytes: int}>
     */
    public function freeing(): array
    {
        $days = config('prodmee.files.retention.deleted_days');
        assert(is_int($days));
        $byDay = [];
        foreach (CompanyFile::query()->onlyTrashed()->whereNull('purged_at')->get(['deleted_at', 'size_bytes', 'declared_bytes']) as $file) {
            $deleted = $file->deleted_at;
            assert($deleted instanceof Carbon);
            $on = $deleted->copy()->addDays($days)->toDateString();
            $byDay[$on] = ($byDay[$on] ?? 0) + ($file->size_bytes ?? $file->declared_bytes);
        }
        ksort($byDay);

        return array_map(fn (string $on, int $bytes) => ['on' => $on, 'bytes' => $bytes], array_keys($byDay), array_values($byDay));
    }
}
