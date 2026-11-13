<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Flags;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turn a feature flag on or off, with a read-back (P1-05, D7; the admin screen is P1-07). Records
 * flag.changed: in the company's activity with --company (setter S3), otherwise in platform
 * activity (P4 = A).
 */
final class FeatureSetCommand extends Command
{
    protected $signature = 'feature:set {flag} {state : on or off} {--company= : A company id, for a company-scoped flag} {--dry-run : Show what would change; change nothing}';

    protected $description = 'Turn a registered feature flag on or off and read it back';

    public function handle(Flags $flags, Activity $activity, Companies $companies, CurrentCompany $current): int
    {
        $flag = (string) $this->argument('flag');
        $state = (string) $this->argument('state');
        $company = $this->option('company');
        $company = is_string($company) && $company !== '' ? $company : null;
        $definition = Flags::registered()[$flag] ?? null;

        if ($definition === null) {
            $this->error("Unknown flag '{$flag}'. Registered: ".implode(', ', array_keys(Flags::registered())).'.');

            return self::FAILURE;
        }
        if (! in_array($state, ['on', 'off'], true)) {
            $this->error("The state must be 'on' or 'off'.");

            return self::FAILURE;
        }
        if (($definition['scope'] === 'company') !== ($company !== null)) {
            $this->error($definition['scope'] === 'company' ? "'{$flag}' is a company flag: pass --company=<id>." : "'{$flag}' is a global flag: --company is not allowed.");

            return self::FAILURE;
        }
        if ($company !== null && ! in_array($company, $companies->ids(), true)) {
            $this->error("No company with id '{$company}'.");

            return self::FAILURE;
        }

        $to = $state === 'on';
        $from = $flags->active($flag, $company);
        $where = $company === null ? 'globally' : "for company {$company}";
        $this->line("{$flag} {$where}: currently ".($from ? 'on' : 'off').'.');

        if ($this->option('dry-run')) {
            $this->info('Dry run: it would be set '.($to ? 'on' : 'off').'. Nothing changed.');

            return self::SUCCESS;
        }

        $readBack = DB::transaction(function () use ($flags, $activity, $current, $flag, $to, $from, $company): bool {
            $readBack = $flags->set($flag, $to, $company);
            $properties = ['flag' => $flag, 'from' => $from, 'to' => $readBack];
            $company === null
                ? $activity->platform(ActivityEvent::FlagChanged, null, 'flag', null, $properties)
                : $current->runAs($company, fn () => $activity->company(ActivityEvent::FlagChanged, null, 'flag', null, $properties));

            return $readBack;
        });
        Log::info('flag.changed', ['flag' => $flag, 'company_id' => $company, 'from' => $from, 'to' => $readBack]);

        if ($readBack !== $to) {
            $this->error("Read-back failed: {$flag} {$where} is ".($readBack ? 'on' : 'off').'.');

            return self::FAILURE;
        }
        $this->info("Read-back: {$flag} {$where} is now ".($readBack ? 'on' : 'off').'.');

        return self::SUCCESS;
    }
}
