<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\FileCollections;
use App\Domain\Platform\Services\LegacyIds;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Removes the stored objects of files nobody needs any more (P1-04 C2 addendum): pending uploads
 * never confirmed and rejected uploads after 24 hours, soft-deleted files (replaced or removed
 * photos and logos) after 30 days. Rows are kept and marked purged_at. A file still referenced (a
 * profile's photo, a company's logo) is never touched. Company files are handled inside each
 * company in turn (setter S3); no cross-tenant read. LEGACY-02 R3: a pending file the old
 * platform's import wrote (a `legacy_id_map` row) is never removed, whatever its age: its object
 * comes with `legacy:files-copy`. It is counted with the referenced ones.
 */
final class PruneFilesCommand extends Command
{
    protected $signature = 'files:prune {--dry-run : Count only; change nothing} {--limit=500 : At most this many files in this run}';

    protected $description = 'Remove the stored objects of expired uploads and deleted files';

    /** @var array<string, array<string, int>> table => counts */
    private array $counts = [];

    private int $left = 0;

    private LegacyIds $legacy;

    public function handle(ObjectStore $store, FileCollections $collections, Companies $companies, CurrentCompany $current, LegacyIds $legacy): int
    {
        $this->legacy = $legacy;
        $dry = (bool) $this->option('dry-run');
        // A command object can be reused within one process (tests, a scheduler): start clean.
        $this->counts = [];
        $this->left = max(0, (int) $this->option('limit'));

        $this->prune('user_files', UserFile::query()->withTrashed(), $store, $collections, $dry);
        foreach ($companies->ids() as $companyId) {
            if ($this->left === 0) {
                break;
            }
            $current->runAs($companyId, fn () => $this->prune('company_files', CompanyFile::query()->withTrashed(), $store, $collections, $dry));
        }

        $this->abortMultipart($store, $dry);

        $this->line($dry ? 'Dry run: nothing changed.' : 'Done.');
        foreach (['user_files', 'company_files'] as $table) {
            $c = $this->counts[$table] ?? [];
            $this->line(sprintf(
                '%s: candidates=%d referenced_skipped=%d %s=%d failed=%d',
                $table,
                $c['candidates'] ?? 0,
                $c['referenced'] ?? 0,
                $dry ? 'would_remove' : 'removed',
                $c['removed'] ?? 0,
                $c['failed'] ?? 0,
            ));
        }

        $m = $this->counts['multipart'] ?? [];
        $this->line(sprintf('multipart: candidates=%d %s=%d failed=%d', $m['candidates'] ?? 0, $dry ? 'would_abort' : 'aborted', $m['aborted'] ?? 0, $m['failed'] ?? 0));

        return self::SUCCESS;
    }

    /**
     * P2-05 (D-B6, TD-027): video uploads in parts never completed are aborted after `multipart_hours`
     * (storage bills parts until then). Within the same --limit; --dry-run counts only.
     */
    private function abortMultipart(ObjectStore $store, bool $dry): void
    {
        $hours = config('prodmee.files.retention.multipart_hours');
        assert(is_int($hours));
        foreach ($store->multipartUploads('company-files/', now()->subHours($hours)->getTimestamp()) as $upload) {
            if ($this->left === 0) {
                return;
            }
            $this->left--;
            $this->add('multipart', 'candidates', 1);
            if ($dry) {
                $this->add('multipart', 'aborted', 1);

                continue;
            }
            try {
                $store->abortMultipart($upload['key'], $upload['uploadId']);
                $this->add('multipart', 'aborted', 1);
            } catch (Throwable) {
                $this->add('multipart', 'failed', 1);
            }
        }
    }

    /** @param  Builder<UserFile>|Builder<CompanyFile>  $query */
    private function prune(string $table, Builder $query, ObjectStore $store, FileCollections $collections, bool $dry): void
    {
        if ($this->left === 0) {
            return;
        }
        /** @var array{pending_hours: int, rejected_hours: int, deleted_days: int} $retention */
        $retention = config('prodmee.files.retention');
        $pendingBefore = now()->subHours($retention['pending_hours']);
        $rejectedBefore = now()->subHours($retention['rejected_hours']);
        $deletedBefore = now()->subDays($retention['deleted_days']);

        $candidates = $query->whereNull('purged_at')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('status', FileStatus::Pending->value)->where('created_at', '<', $pendingBefore))
                ->orWhere(fn (Builder $q) => $q->where('status', FileStatus::Rejected->value)->where('updated_at', '<', $rejectedBefore))
                ->orWhere(fn (Builder $q) => $q->whereNotNull('deleted_at')->where('deleted_at', '<', $deletedBefore)))
            ->orderBy('created_at')->orderBy('id')
            ->limit($this->left)
            ->get();

        $this->add($table, 'candidates', $candidates->count());
        $this->left -= $candidates->count();

        foreach ($candidates->groupBy('collection') as $collection => $files) {
            /** @var list<string> $ids */
            $ids = array_values($files->pluck('id')->all());
            $referenced = $collections->referenced((string) $collection, $ids);
            if ($table === 'company_files') {
                /** @var list<string> $pending */
                $pending = array_values($files->filter(fn ($f) => $f->status === FileStatus::Pending)->pluck('id')->all());
                $referenced = [...$referenced, ...$this->legacy->imported('company_files', $pending)];
            }
            foreach ($files as $file) {
                if (in_array($file->id, $referenced, true)) {
                    $this->add($table, 'referenced', 1);

                    continue;
                }
                if ($dry) {
                    $this->add($table, 'removed', 1);

                    continue;
                }
                try {
                    foreach ($file->objectKeys() as $key) {
                        $store->delete($key);
                    }
                    $file->forceFill(['purged_at' => now()])->save();
                    $this->add($table, 'removed', 1);
                } catch (Throwable) {
                    $this->add($table, 'failed', 1);
                }
            }
        }
    }

    private function add(string $table, string $key, int $n): void
    {
        $this->counts[$table][$key] = ($this->counts[$table][$key] ?? 0) + $n;
    }
}
