<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Row counts of every table, read only (LEGACY-02: the restore check of TD-085 and the cutover's
 * reconciliation, on a database reached only from a task). Table names and numbers only.
 */
final class DbCountsCommand extends Command
{
    protected $signature = 'db:counts';

    protected $description = 'Print the row count of every table (read only)';

    public function handle(): int
    {
        $this->line('Database '.DB::connection()->getDatabaseName().':');
        $tables = Schema::getTableListing(schemaQualified: false);
        sort($tables);
        foreach ($tables as $table) {
            $this->line(sprintf('%-40s %d', $table, DB::table($table)->count()));
        }

        return self::SUCCESS;
    }
}
