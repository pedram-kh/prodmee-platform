<?php

namespace App\Domain\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deletes failed jobs older than 7 days (P1-05, D8, D9): their payloads can hold an email. Laravel's
 * queue:prune-failed has no --dry-run, which every scheduled command here must have.
 */
final class PruneFailedJobsCommand extends Command
{
    public const DAYS = 7;

    protected $signature = 'jobs:prune-failed {--dry-run : Count only; change nothing} {--limit=5000 : At most this many rows}';

    protected $description = 'Delete failed jobs older than 7 days';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $ids = DB::table('failed_jobs')->where('failed_at', '<', now()->subDays(self::DAYS))
            ->orderBy('failed_at')->limit(max(0, (int) $this->option('limit')))->pluck('id')->all();
        $deleted = $dry ? 0 : DB::table('failed_jobs')->whereIn('id', $ids)->delete();

        $count = $dry ? count($ids) : $deleted;
        Log::info('jobs.failed_pruned', ['count' => $count, 'dry_run' => $dry]);
        $this->line(($dry ? 'Dry run: nothing changed. would_delete=' : 'Done. deleted=').$count);

        return self::SUCCESS;
    }
}
