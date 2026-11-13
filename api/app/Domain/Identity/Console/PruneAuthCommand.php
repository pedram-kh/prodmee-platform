<?php

namespace App\Domain\Identity\Console;

use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\PersonalAccessToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Deletes sign-in codes 24 hours after they expire and tokens 7 days after they expire (P1-05,
 * D9, P12 = A). Nothing still valid is touched. Scheduled daily; --dry-run counts only.
 */
final class PruneAuthCommand extends Command
{
    public const CODE_HOURS = 24;

    public const TOKEN_DAYS = 7;

    protected $signature = 'auth:prune {--dry-run : Count only; change nothing} {--limit=5000 : At most this many rows per table}';

    protected $description = 'Delete expired sign-in codes (after 24 h) and expired tokens (after 7 days)';

    public function handle(): int
    {
        $limit = max(0, (int) $this->option('limit'));
        $dry = (bool) $this->option('dry-run');

        $codes = LoginCode::query()->where('expires_at', '<', now()->subHours(self::CODE_HOURS))->orderBy('expires_at')->limit($limit)->pluck('id')->all();
        $tokens = PersonalAccessToken::query()->whereNotNull('expires_at')->where('expires_at', '<', now()->subDays(self::TOKEN_DAYS))->orderBy('expires_at')->limit($limit)->pluck('id')->all();

        $deletedCodes = $dry ? 0 : LoginCode::query()->whereIn('id', $codes)->delete();
        $deletedTokens = $dry ? 0 : PersonalAccessToken::query()->whereIn('id', $tokens)->delete();
        assert(is_int($deletedCodes) && is_int($deletedTokens));

        $verb = $dry ? 'would_delete' : 'deleted';
        $codeCount = $dry ? count($codes) : $deletedCodes;
        $tokenCount = $dry ? count($tokens) : $deletedTokens;
        $summary = ['login_codes' => $codeCount, 'tokens' => $tokenCount];
        Log::info('auth.pruned', $summary + ['dry_run' => $dry]);
        $this->line(($dry ? 'Dry run: nothing changed. ' : 'Done. ')."{$verb}: login_codes={$codeCount} tokens={$tokenCount}");

        return self::SUCCESS;
    }
}
