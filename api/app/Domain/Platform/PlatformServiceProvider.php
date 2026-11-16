<?php

namespace App\Domain\Platform;

use App\Domain\Platform\Console\CheckWorkerCommand;
use App\Domain\Platform\Console\FeatureSetCommand;
use App\Domain\Platform\Console\PruneFailedJobsCommand;
use App\Domain\Platform\Console\PruneFilesCommand;
use App\Domain\Platform\Console\PruneNotificationsCommand;
use App\Domain\Platform\Console\SchedulerHeartbeatCommand;
use App\Domain\Platform\Console\StorageCorsCommand;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\FileCollections;
use App\Domain\Platform\Services\Flags;
use App\Support\Mail\OutboundMailGate;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

/**
 * Platform wiring (P1-04): the file collection registry (one per application, so the owning
 * domains' handlers registered at boot are seen by the worker too) and the storage commands.
 */
class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FileCollections::class);
        // P2-02 half 2 walk G2: holds one partner write's events; forgotten between jobs and requests.
        $this->app->scoped(Activity::class);
    }

    public function boot(): void
    {
        // Feature flags (P1-05, D7): every registered flag, with its environment default (P5 = A).
        foreach (Flags::registered() as $name => $flag) {
            Feature::define($name, fn (mixed $scope = null): bool => $this->app->environment($flag['default_on_in']));
        }
        // A long-running worker must never act on a stale flag (inventory I4, premise 3).
        Queue::before(fn () => Feature::flushCache());
        // The mail.outbound gate (P6 = A; C1, C2).
        Event::listen(MessageSending::class, [OutboundMailGate::class, 'handle']);

        if ($this->app->runningInConsole()) {
            $this->commands([StorageCorsCommand::class, PruneFilesCommand::class, CheckWorkerCommand::class, FeatureSetCommand::class, PruneNotificationsCommand::class, PruneFailedJobsCommand::class, SchedulerHeartbeatCommand::class]);
        }
    }
}
