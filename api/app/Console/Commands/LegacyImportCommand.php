<?php

namespace App\Console\Commands;

use App\Console\Legacy\HandoverBucket;
use App\Console\Legacy\LegacyBuckets;
use App\Console\Legacy\LegacyExport;
use App\Console\Legacy\LegacyImporter;
use App\Console\Legacy\LegacyRefused;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The one-time import of the old platform's export into a new company (LEGACY-01; MIGRATION-PLAN
 * §3-4, tenancy.md X8 and S3). Local (rehearsal) and production only. Prints counts, codes and old
 * row ids only, never a name, title, email or file name. Exits 1 when a row failed or it refused.
 */
final class LegacyImportCommand extends Command
{
    protected $signature = 'legacy:import
        {--source= : The export folder (outside every git repository), or s3://<handover bucket>/<folder>/ in production}
        {--dry-run : Do everything in a transaction that is rolled back; write nothing}
        {--only= : One or more entities, comma separated (the import company is created with users)}
        {--limit= : At most this many new rows per entity}
        {--company-name=Ítaca Films : The import company\'s name (ruling Q2)}
        {--manifest= : Where to write the files manifest for the copy (outside every git repository), or s3://<handover bucket>/<key>}';

    protected $description = 'Import the old platform\'s export into a new company (LEGACY-01)';

    public function handle(LegacyImporter $importer, LegacyBuckets $buckets): int
    {
        $fetched = null;
        $manifestUpload = null;
        try {
            if (! $this->laravel->environment(['local', 'production'])) {
                throw new LegacyRefused('legacy:import runs only in the local and production environments.');
            }
            $source = $this->option('source');
            if (! is_string($source) || $source === '') {
                throw new LegacyRefused('--source is required.');
            }
            $only = $this->only();
            $limit = $this->limit();
            $name = trim((string) $this->option('company-name'));
            if ($name === '' || mb_strlen($name) > 120) {
                throw new LegacyRefused('--company-name must be 1 to 120 characters.');
            }
            // LEGACY-02 A2: in production the export comes from the private handover bucket into a
            // temporary folder of this task, removed when the command ends (finally, below).
            $s3Source = LegacyBuckets::s3Uri($source);
            if ($s3Source !== null) {
                $fetched = $buckets->handover($s3Source[0])->fetchExport($s3Source[1]);
                $source = $fetched;
            }
            $s3Manifest = LegacyBuckets::s3Uri((string) $this->option('manifest'));
            if ($s3Manifest !== null) {
                $manifestUpload = $s3Manifest;
                $manifest = (string) tempnam(sys_get_temp_dir(), 'prodmee-manifest-');
            } else {
                $manifest = $this->manifest();
            }
            $export = LegacyExport::open($source);
            $dryRun = (bool) $this->option('dry-run');

            $connection = DB::connection();
            $this->line(($dryRun ? 'DRY RUN (nothing is written). ' : '').'Export '.$export->suffix.'; database '.$connection->getDatabaseName().'.');
            $report = $importer->run($export, $name, $dryRun, $only, $limit, $manifest);
            clearstatcache();
            if ($manifestUpload !== null && ! $dryRun && is_string($manifest) && (int) filesize($manifest) > 0) {
                $buckets->handover($manifestUpload[0])->put($manifestUpload[1], $manifest);
                $this->line('Manifest written to s3://'.$manifestUpload[0].'/'.$manifestUpload[1].'.');
            }
        } catch (LegacyRefused $e) {
            $this->error('Refused: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($fetched !== null) {
                HandoverBucket::removeFolder($fetched);
            }
            if ($manifestUpload !== null && isset($manifest)) {
                @unlink($manifest);
            }
        }

        $this->table(['Entity', 'Old', 'Imported', 'Skipped', 'Left out', 'Failed', 'Notes'], $report->rows());
        foreach ($report->lists() as $title => $lines) {
            $this->newLine();
            $this->line($title.' ('.count($lines).')');
            foreach ($lines as $line) {
                $this->line('  - '.$line);
            }
        }
        $this->newLine();
        $failed = $report->failedTotal();
        $this->line('Export file hashes (SHA-256): '.implode(', ', array_map(fn ($t, $h) => $t.' '.substr($h, 0, 12), array_keys($export->hashes), $export->hashes)));
        $this->line(($failed === 0 ? 'Failed: 0.' : "Failed: {$failed}.").($dryRun ? ' Dry run: rolled back.' : ''));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<string>|null */
    private function only(): ?array
    {
        $only = $this->option('only');
        if (! is_string($only) || $only === '') {
            return null;
        }
        $names = array_values(array_filter(array_map('trim', explode(',', $only))));
        $unknown = array_diff($names, LegacyImporter::ENTITIES);
        if ($names === [] || $unknown !== []) {
            throw new LegacyRefused('--only takes: '.implode(', ', LegacyImporter::ENTITIES).'.');
        }

        return $names;
    }

    private function limit(): ?int
    {
        $limit = $this->option('limit');
        if ($limit === null || $limit === '') {
            return null;
        }
        if (preg_match('/^[1-9][0-9]{0,6}$/', (string) $limit) !== 1) {
            throw new LegacyRefused('--limit must be a positive whole number.');
        }

        return (int) $limit;
    }

    private function manifest(): ?string
    {
        $path = $this->option('manifest');
        if (! is_string($path) || $path === '') {
            return null;
        }
        $dir = realpath(dirname($path));
        if ($dir === false) {
            throw new LegacyRefused('The manifest\'s folder does not exist.');
        }
        LegacyExport::refuseInsideRepository($dir, 'The manifest\'s folder');

        return $dir.'/'.basename($path);
    }
}
