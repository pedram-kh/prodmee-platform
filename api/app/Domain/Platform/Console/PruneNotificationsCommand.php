<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Models\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Deletes old notifications (P1-05, D9, P12 = A): read ones 90 days after they were read, unread
 * ones 365 days after they were created. Scheduled daily; --dry-run counts only.
 */
final class PruneNotificationsCommand extends Command
{
    protected $signature = 'notifications:prune {--dry-run : Count only; change nothing} {--limit=5000 : At most this many rows in this run}';

    protected $description = 'Delete read notifications after 90 days and unread ones after 365';

    public function handle(): int
    {
        /** @var array{read_days: int, unread_days: int} $retention */
        $retention = config('prodmee.notifications.retention');
        $limit = max(0, (int) $this->option('limit'));
        $query = fn () => Notification::query()->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereNotNull('read_at')->where('read_at', '<', now()->subDays($retention['read_days'])))
            ->orWhere(fn ($q) => $q->whereNull('read_at')->where('created_at', '<', now()->subDays($retention['unread_days']))));

        $ids = $query()->orderBy('created_at')->limit($limit)->pluck('id')->all();
        $dry = (bool) $this->option('dry-run');
        $deleted = $dry ? 0 : Notification::query()->whereIn('id', $ids)->delete();

        $summary = ['candidates' => count($ids), ($dry ? 'would_delete' : 'deleted') => $dry ? count($ids) : $deleted];
        Log::info('notifications.pruned', $summary + ['dry_run' => $dry]);
        $this->line(($dry ? 'Dry run: nothing changed. ' : 'Done. ').'notifications: '.http_build_query($summary, '', ' '));

        return self::SUCCESS;
    }
}
