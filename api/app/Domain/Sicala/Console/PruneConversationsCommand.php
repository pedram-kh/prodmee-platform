<?php

namespace App\Domain\Sicala\Console;

use App\Domain\Platform\Services\Files;
use App\Domain\Sicala\Conversations\ChatFiles;
use App\Domain\Sicala\Models\CompanyConversation;
use App\Domain\Sicala\Models\Conversation;
use App\Domain\Sicala\Models\ConversationFile;
use App\Domain\Sicala\Models\UserConversation;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Removes for good the Sícala conversations deleted more than 30 days ago, with their messages and
 * tool runs (P1-06, P9 = A). Company conversations are pruned inside each company in turn (setter
 * S3: the company is named explicitly). Usage rows are kept: they are the billing record.
 */
final class PruneConversationsCommand extends Command
{
    private ?Files $files = null;

    protected $signature = 'sicala:prune {--dry-run : Count only; change nothing} {--limit=500 : At most this many conversations in this run}';

    protected $description = 'Remove Sícala conversations deleted more than 30 days ago, with their messages, tool runs and files; and chat files never filed after 30 days';

    public function handle(Companies $companies, CurrentCompany $current, ChatFiles $chatFiles, Files $files): int
    {
        $this->files = $files;
        $dry = (bool) $this->option('dry-run');
        $limit = max(1, (int) (is_numeric($l = $this->option('limit')) ? $l : 500));
        $before = now()->subDays(30);
        $removed = 0;

        $removed += $this->prune(UserConversation::query()->onlyTrashed()->where('deleted_at', '<', $before)->limit($limit)->get()->all(), $dry);
        foreach ($companies->ids() as $companyId) {
            if ($removed >= $limit) {
                break;
            }
            $removed += $current->runAs($companyId, fn (): int => $this->prune(
                CompanyConversation::query()->onlyTrashed()->where('deleted_at', '<', $before)->limit($limit - $removed)->get()->all(),
                $dry,
            ));
        }

        // P2-06 C-S5 (D-C3, QC2 = B): files dropped into a conversation and never filed, after 30 days.
        $chat = 0;
        foreach ($companies->ids() as $companyId) {
            if ($chat >= $limit) {
                break;
            }
            $chat += $current->runAs($companyId, fn (): int => $chatFiles->prune($limit - $chat, $dry));
        }

        Log::info('sicala.prune', ['removed' => $dry ? 0 : $removed, 'chat_files' => $dry ? 0 : $chat, 'dry_run' => $dry]);
        $this->info(($dry ? '[dry-run] would remove ' : 'removed ').$removed.' conversation(s) and '.$chat.' chat file(s).');

        return self::SUCCESS;
    }

    /** @param  array<int, Conversation>  $conversations */
    private function prune(array $conversations, bool $dry): int
    {
        if (! $dry) {
            foreach ($conversations as $conversation) {
                DB::transaction(function () use ($conversation): void {
                    // P2-06 C-S5: its files go with it (their objects by files:prune).
                    if ($conversation instanceof CompanyConversation) {
                        foreach (ConversationFile::query()->where('conversation_id', $conversation->id)->get() as $link) {
                            $link->delete();
                            $this->files?->remove(ChatFiles::COLLECTION, $link->file_id);
                        }
                    }
                    $conversation::toolRunClass()::query()->where('conversation_id', $conversation->id)->delete();
                    $conversation::messageClass()::query()->where('conversation_id', $conversation->id)->delete();
                    $conversation->forceDelete();
                });
            }
        }

        return count($conversations);
    }
}
