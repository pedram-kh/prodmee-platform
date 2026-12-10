<?php

namespace App\Console\Legacy;

use App\Domain\Platform\Actions\ConfirmUpload;
use App\Domain\Platform\Actions\ProcessUpload;
use App\Domain\Platform\Actions\VideoUpload;
use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Services\FileCollections;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\LegacyIds;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Tenancy\Models\Company;
use App\Support\Tenancy\CurrentCompany;
use Throwable;

/**
 * `legacy:files-copy` (LEGACY-02 A1; MIGRATION-PLAN §3, TD-030, TD-116). For each file of the
 * import's manifest, inside the import company (setter S3, `runAs`; no new setter):
 *
 * 1. the file row is still `pending` (a `ready` or `rejected` one is skipped: copied and decided in
 *    an earlier run);
 * 2. its old key passes the TD-030 rule (under `projects/<old project id>/<slot>/`, and that old
 *    project is the one the file belongs to now) and the target is the server-built key;
 * 3. the old object exists (HEAD on the OLD bucket; missing: listed, the file stays pending);
 * 4. a server-side copy into `incoming/<key>` of the NEW bucket (skipped when an identical copy is
 *    already there), then SHA-256 of the old object and of the copy compared;
 * 5. the upload's own checks (size within the collection's limit, the first bytes) and the
 *    platform's own processing (`ProcessUpload`, run here, not queued), which makes it `ready` or
 *    `rejected`. A cover is set on its project when its file is ready (`ProjectCover::ready`).
 *
 * The old bucket is only read (LegacyBucket: HEAD and GET; the copy is a call on the new bucket).
 * Counts, codes and ids only, never a name or a key.
 */
final class LegacyFilesCopier
{
    public const COLUMNS = ['copied', 'skipped', 'missing', 'rejected', 'failed'];

    /** @var array<string, array<string, int>> collection => column => count */
    private array $counts = [];

    /** @var array<string, list<string>> */
    private array $lists = [];

    public function __construct(
        private readonly ObjectStore $store,
        private readonly CurrentCompany $current,
        private readonly LegacyIds $ids,
        private readonly Files $files,
        private readonly FileCollections $collections,
        private readonly ConfirmUpload $confirm,
        private readonly ProcessUpload $process,
    ) {}

    /**
     * @param  array{source_export?: mixed, company_id?: mixed, files?: mixed}  $manifest
     *
     * @throws LegacyRefused
     */
    public function run(array $manifest, LegacyBucket $old, bool $dryRun, ?int $limit): void
    {
        $this->counts = [];
        $this->lists = [];
        $companyId = $manifest['company_id'] ?? null;
        $export = $manifest['source_export'] ?? null;
        $entries = $manifest['files'] ?? null;
        if (! is_string($companyId) || ! is_string($export) || ! is_array($entries) || ! array_is_list($entries)) {
            throw new LegacyRefused('The manifest is not one the import wrote (company_id, source_export, files).');
        }
        if ($old->bucket === $this->store->bucket()) {
            throw new LegacyRefused('The old bucket is the platform\'s own files bucket.');
        }
        $old->assertReadable();
        if (Company::query()->whereKey($companyId)->doesntExist()) {
            throw new LegacyRefused('The manifest\'s company is not in this database.');
        }
        $this->current->runAs($companyId, function () use ($export): void {
            if (! $this->ids->isImportCompany() || $this->ids->companyExport() !== $export) {
                throw new LegacyRefused('The manifest\'s company is not the import of export '.$export.' in this database.');
            }
        });

        $done = 0;
        foreach ($entries as $entry) {
            if (! is_array($entry) || ! is_string($entry['file_id'] ?? null)) {
                $this->add('unknown', 'failed', 'a manifest entry with no file id');

                continue;
            }
            if ($limit !== null && $done >= $limit) {
                break;
            }
            /** @var array<string, mixed> $entry */
            $this->current->runAs($companyId, fn () => $this->one($entry, $old, $dryRun));
            $done++;
        }
    }

    /** @return list<list<string|int>> one row per collection, then the total */
    public function rows(): array
    {
        $rows = [];
        $total = array_fill_keys(self::COLUMNS, 0);
        ksort($this->counts);
        foreach ($this->counts as $collection => $c) {
            $row = [$collection];
            foreach (self::COLUMNS as $col) {
                $row[] = $c[$col] ?? 0;
                $total[$col] += $c[$col] ?? 0;
            }
            $rows[] = $row;
        }
        $rows[] = ['total', ...array_values($total)];

        return $rows;
    }

    /** @return array<string, list<string>> */
    public function lists(): array
    {
        return $this->lists;
    }

    public function failedTotal(): int
    {
        return array_sum(array_map(fn (array $c) => $c['failed'] ?? 0, $this->counts));
    }

    /** @param  array<string, mixed>  $entry */
    private function one(array $entry, LegacyBucket $old, bool $dryRun): void
    {
        $fileId = is_string($entry['file_id'] ?? null) ? $entry['file_id'] : '';
        $file = CompanyFile::query()->find($fileId);
        if (! $file instanceof CompanyFile) {
            $this->add('unknown', 'failed', "file {$fileId}: no such file row in the import company");

            return;
        }
        $collection = $file->collection;
        $label = 'old file #'.($this->ids->oldId('company_files', $file->id) ?? '?');

        if ($file->status === FileStatus::Ready) {
            $this->add($collection, 'skipped');

            return;
        }
        if ($file->status === FileStatus::Rejected) {
            $this->add($collection, 'skipped', null);
            $this->lists['Rejected in an earlier run'][] = "{$label} ({$collection}): ".($file->rejection_reason->value ?? '?');

            return;
        }

        try {
            $legacyKey = $entry['legacy_key'] ?? null;
            $check = $this->keyProblem($file, is_string($legacyKey) ? $legacyKey : '', $entry['target_key'] ?? null);
            if ($check !== null) {
                $this->add($collection, 'failed', "{$label} ({$collection}): {$check}");

                return;
            }
            /** @var string $legacyKey */
            $size = $old->size($legacyKey);
            if ($size === null) {
                $this->add($collection, 'missing', "{$label} ({$collection})");

                return;
            }
            $max = $this->files->collection($collection)->maxBytesFor($file->declared_type);
            if ($size > $max) {
                if (! $dryRun) {
                    $this->confirm->reject($file, RejectionReason::TooLarge);
                }
                $this->add($collection, 'rejected', "{$label} ({$collection}): too_large");

                return;
            }
            if ($dryRun) {
                // Would copy: counted as copied in a dry run (nothing written, no copy made).
                $this->add($collection, 'copied');

                return;
            }

            if (in_array($file->declared_type, VideoUpload::types(), true)) {
                // A video is kept as uploaded at its original key and checked by its first bytes, as
                // a video upload is (VideoUpload::complete); it has no processing step.
                $this->copy($file, $old, $legacyKey, $file->originalKey());
                $length = config('prodmee.files.video.head_bytes');
                if (! VideoUpload::isVideo($this->store->firstBytes($file->originalKey(), is_int($length) ? $length : 64))) {
                    $this->store->delete($file->originalKey());
                    $file->forceFill(['status' => FileStatus::Rejected, 'rejection_reason' => RejectionReason::WrongType])->save();
                    $this->collections->rejected($file->collection, $file->id);
                    $this->add($collection, 'rejected', "{$label} ({$collection}): wrong_type");

                    return;
                }
                $file->forceFill(['status' => FileStatus::Ready, 'mime_type' => $file->declared_type, 'size_bytes' => $size, 'meta' => ['original' => true, 'video' => true], 'processed_at' => now()])->save();
                $this->add($collection, 'copied');

                return;
            }

            $this->copy($file, $old, $legacyKey, $file->incomingKey());

            if (! $this->confirm->matchesDeclaredType($file)) {
                $this->confirm->reject($file, RejectionReason::WrongType);
                $this->add($collection, 'rejected', "{$label} ({$collection}): wrong_type");

                return;
            }
            $file->forceFill([
                'status' => FileStatus::Processing,
                'size_bytes' => $size,
                'declared_bytes' => $file->declared_bytes > 0 ? $file->declared_bytes : $size,
            ])->save();
            try {
                ($this->process)($file->refresh());
            } catch (Throwable $e) {
                // Back to pending: a re-run copies (or finds the copy) and processes it again.
                $file->forceFill(['status' => FileStatus::Pending])->save();
                throw $e;
            }
            $file->refresh();
            if ($file->status === FileStatus::Ready) {
                $this->add($collection, 'copied');
            } else {
                $this->add($collection, 'rejected', "{$label} ({$collection}): ".($file->rejection_reason->value ?? $file->status->value));
            }
        } catch (ChecksumDiffers) {
            $this->add($collection, 'failed', "{$label} ({$collection}): the copy's SHA-256 differs from the old object's");
        } catch (Throwable $e) {
            $this->add($collection, 'failed', "{$label} ({$collection}): unexpected error (".class_basename($e).')');
        }
    }

    /**
     * TD-030: the old key is under its own old project and slot, that old project is the one the
     * file belongs to now, and the target is the key the server built. Null when it passes.
     */
    private function keyProblem(CompanyFile $file, string $legacyKey, mixed $target): ?string
    {
        if ($target !== $file->incomingKey()) {
            return 'the manifest\'s target is not the key the server built';
        }
        $metaKey = $file->meta['legacy_key'] ?? null;
        if ($metaKey !== $legacyKey) {
            return 'the manifest\'s old key differs from the file row\'s';
        }
        if (preg_match('#^projects/(\d+)/(cover|file|script|bible|budget)/[^/]#', $legacyKey, $m) !== 1 || str_contains($legacyKey, '..') || strlen($legacyKey) > 1024) {
            return 'its old key is not under a project and slot (TD-030)';
        }
        $context = $file->meta['context'] ?? null;
        $project = $file->collection === 'project_cover'
            ? (is_array($context) ? ($context['project'] ?? null) : null)
            : ProjectDocument::query()->withTrashed()->where('file_id', $file->id)->value('project_id');
        if (! is_string($project) || $this->ids->newId('projects', $m[1]) !== $project) {
            return 'its old key is under another project than its own (TD-030)';
        }
        if (($m[2] === 'cover') !== ($file->collection === 'project_cover')) {
            return 'its old key\'s slot does not match its collection (TD-030)';
        }

        return null;
    }

    /** @throws ChecksumDiffers */
    private function copy(CompanyFile $file, LegacyBucket $old, string $legacyKey, string $to): void
    {
        $oldHash = $old->sha256($legacyKey) ?? throw new ChecksumDiffers;
        $present = $this->store->head($to) !== null
            && $this->store->withLocalCopy($to, fn ($local) => $local !== null && hash_file('sha256', $local->path()) === $oldHash);
        if (! $present) {
            $this->store->copyFromBucket($old->bucket, $legacyKey, $to, $file->declared_type);
        }
        $newHash = $this->store->withLocalCopy($to, fn ($local) => $local === null ? null : (string) hash_file('sha256', $local->path()));
        if ($newHash !== $oldHash) {
            try {
                $this->store->delete($to);
            } catch (Throwable) {
                // files:prune and the incoming/ lifecycle remove any leftover.
            }
            throw new ChecksumDiffers;
        }
    }

    private function add(string $collection, string $column, ?string $line = null): void
    {
        $this->counts[$collection][$column] = ($this->counts[$collection][$column] ?? 0) + 1;
        if ($line !== null) {
            $title = ['missing' => 'Missing in the old bucket', 'rejected' => 'Rejected by the content checks', 'failed' => 'Failed'][$column] ?? ucfirst($column);
            $this->lists[$title][] = $line;
        }
    }
}
