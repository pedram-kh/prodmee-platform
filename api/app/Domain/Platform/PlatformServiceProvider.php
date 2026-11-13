<?php

namespace App\Domain\Platform;

use App\Domain\Platform\Console\CheckWorkerCommand;
use App\Domain\Platform\Console\PruneFilesCommand;
use App\Domain\Platform\Console\StorageCorsCommand;
use App\Domain\Platform\Services\FileCollections;
use Illuminate\Support\ServiceProvider;

/**
 * Platform wiring (P1-04): the file collection registry (one per application, so the owning
 * domains' handlers registered at boot are seen by the worker too) and the storage commands.
 */
class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FileCollections::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([StorageCorsCommand::class, PruneFilesCommand::class, CheckWorkerCommand::class]);
        }
    }
}
