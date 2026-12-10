<?php

namespace App\Console\Commands;

use App\Console\Legacy\LegacyBuckets;
use App\Console\Legacy\LegacyExport;
use App\Console\Legacy\LegacyFilesCopier;
use App\Console\Legacy\LegacyRefused;
use Illuminate\Console\Command;
use JsonException;

/**
 * The copy of the old platform's files into the new bucket (LEGACY-02 A1; MIGRATION-PLAN §3, TD-116).
 * Reads the import's manifest; reads the OLD bucket only (HEAD and GET), copies server-side into the
 * new bucket, compares SHA-256, then the platform's own processing makes each file ready or rejected.
 * Re-runnable: a file already copied and decided is skipped. Local and production only. Exits 1 when
 * a file failed or it refused. Prints counts, codes and old row ids only.
 */
final class LegacyFilesCopyCommand extends Command
{
    protected $signature = 'legacy:files-copy
        {--manifest= : The manifest legacy:import wrote (a path outside every repository, or s3://<handover bucket>/<key>)}
        {--old-bucket= : The old platform\'s S3 bucket (read only)}
        {--old-region= : The old bucket\'s region, when it is not the platform\'s}
        {--dry-run : Check every file (key, existence, size) and copy nothing}
        {--limit= : At most this many manifest entries in this run}';

    protected $description = 'Copy the old platform\'s files into the new bucket and process them (LEGACY-02)';

    public function handle(LegacyFilesCopier $copier, LegacyBuckets $buckets): int
    {
        $downloaded = null;
        try {
            if (! $this->laravel->environment(['local', 'production'])) {
                throw new LegacyRefused('legacy:files-copy runs only in the local and production environments.');
            }
            $oldBucket = $this->option('old-bucket');
            if (! is_string($oldBucket) || preg_match('/^[a-z0-9][a-z0-9.\-]{1,61}[a-z0-9]$/', $oldBucket) !== 1) {
                throw new LegacyRefused('--old-bucket is required (a bucket name).');
            }
            $region = $this->option('old-region');
            $region = is_string($region) && $region !== '' ? $region : null;
            $limit = $this->option('limit');
            if ($limit !== null && $limit !== '' && preg_match('/^[1-9][0-9]{0,6}$/', (string) $limit) !== 1) {
                throw new LegacyRefused('--limit must be a positive whole number.');
            }
            $path = $this->option('manifest');
            if (! is_string($path) || $path === '') {
                throw new LegacyRefused('--manifest is required.');
            }
            $s3 = LegacyBuckets::s3Uri($path);
            if ($s3 !== null) {
                $downloaded = (string) tempnam(sys_get_temp_dir(), 'prodmee-manifest-');
                $buckets->handover($s3[0])->download($s3[1], $downloaded);
                $path = $downloaded;
            } else {
                $real = realpath($path);
                if ($real === false || ! is_file($real)) {
                    throw new LegacyRefused('The manifest does not exist.');
                }
                LegacyExport::refuseInsideRepository(dirname($real), 'The manifest');
                $path = $real;
            }
            try {
                $manifest = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new LegacyRefused('The manifest is not valid JSON.');
            }
            if (! is_array($manifest)) {
                throw new LegacyRefused('The manifest is not one the import wrote.');
            }
            $dryRun = (bool) $this->option('dry-run');
            $this->line(($dryRun ? 'DRY RUN (no copy, nothing written). ' : '').'Manifest of export '.(is_string($manifest['source_export'] ?? null) ? $manifest['source_export'] : '?').'; '.(is_array($manifest['files'] ?? null) ? count($manifest['files']) : 0).' files.');
            /** @var array{source_export?: mixed, company_id?: mixed, files?: mixed} $manifest */
            $copier->run($manifest, $buckets->old($oldBucket, $region), $dryRun, $limit === null || $limit === '' ? null : (int) $limit);
        } catch (LegacyRefused $e) {
            $this->error('Refused: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($downloaded !== null) {
                @unlink($downloaded);
            }
        }

        $this->table(['Collection', 'Copied', 'Skipped', 'Missing in the old bucket', 'Rejected by content checks', 'Failed'], $copier->rows());
        foreach ($copier->lists() as $title => $lines) {
            $this->newLine();
            $this->line($title.' ('.count($lines).')');
            foreach ($lines as $line) {
                $this->line('  - '.$line);
            }
        }
        $failed = $copier->failedTotal();
        $this->newLine();
        $this->line(($failed === 0 ? 'Failed: 0.' : "Failed: {$failed}.").($dryRun ? ' Dry run: nothing copied.' : ''));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
