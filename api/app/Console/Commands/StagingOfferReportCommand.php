<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pedram's walk Z4 (2026-12-08), staging only: which rule refused a Sícala offer, read without opening
 * the database. For one company tool run: its tool, status and error code; the story named in its
 * arguments and that story's status; and every offer on that story (any company, tenancy X15): id,
 * status, exclusive, deal type, when, and whether it is the run's company's (yes or no, never another
 * company's id or name). Ids, codes and dates only. Reads only; writes nothing.
 */
final class StagingOfferReportCommand extends Command
{
    protected $signature = 'staging:offer-report {--run= : The Sícala tool run id}';

    protected $description = 'Staging only: the refusal of a Sícala offer and the offers on its story (read-only, codes only)';

    public function handle(): int
    {
        if (! $this->laravel->environment('staging')) {
            $this->error('staging:offer-report runs only when APP_ENV=staging. Nothing was read.');

            return self::FAILURE;
        }
        $id = strtolower((string) $this->option('run'));
        if (! Str::isUuid($id)) {
            $this->error('--run must be a tool run id.');

            return self::FAILURE;
        }
        $run = DB::table('company_ai_tool_runs')->where('id', $id)->first(['tool', 'status', 'error_code', 'company_id', 'arguments', 'created_at']);
        if ($run === null) {
            $this->error('No such tool run.');

            return self::FAILURE;
        }
        $arguments = json_decode(is_string($run->arguments) ? $run->arguments : '{}', true);
        $storyId = is_array($arguments) && is_string($arguments['storyId'] ?? null) && Str::isUuid($arguments['storyId']) ? strtolower($arguments['storyId']) : null;
        $this->line("run: tool={$this->text($run->tool)} status={$this->text($run->status)} error={$this->text($run->error_code ?? '-')} at={$this->text($run->created_at)}");
        if ($storyId === null) {
            $this->line('story: none in the arguments');

            return self::SUCCESS;
        }
        $story = DB::table('stories')->where('id', $storyId)->first(['status']);
        $this->line("story: id={$storyId} status={$this->text($story->status ?? 'missing')}");
        $offers = DB::table('offers')->where('story_id', $storyId)->orderBy('created_at')->orderBy('id')
            ->get(['id', 'company_id', 'status', 'exclusive', 'deal_type', 'created_at']);
        $this->line('offers: '.$offers->count());
        foreach ($offers as $o) {
            $this->line(sprintf(
                'offer: id=%s status=%s exclusive=%s deal=%s this_company=%s at=%s',
                $this->text($o->id), $this->text($o->status), $o->exclusive ? 'yes' : 'no', $this->text($o->deal_type),
                $o->company_id === $run->company_id ? 'yes' : 'no', $this->text($o->created_at),
            ));
        }

        return self::SUCCESS;
    }

    private function text(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '-';
    }
}
