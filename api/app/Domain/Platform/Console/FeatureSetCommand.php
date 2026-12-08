<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Actions\SwitchFlag;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\Flags;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Console\Command;

/**
 * Turn a feature flag on or off, with a read-back (P1-05, D7; the admin screen is P1-07). Records
 * flag.changed: in the company's activity with --company (setter S3), otherwise in platform
 * activity (P4 = A).
 */
final class FeatureSetCommand extends Command
{
    protected $signature = 'feature:set {flag} {state : on or off} {--company= : A company id, for a company-scoped flag} {--dry-run : Show what would change; change nothing}';

    protected $description = 'Turn a registered feature flag on or off and read it back';

    public function handle(Flags $flags, Companies $companies, SwitchFlag $switch): int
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
        // CH-012: a `global_company` flag takes both: globally, or a company kept out (off) or following
        // the global value (on).
        if ($definition['scope'] !== 'global_company' && ($definition['scope'] === 'company') !== ($company !== null)) {
            $this->error($definition['scope'] === 'company' ? "'{$flag}' is a company flag: pass --company=<id>." : "'{$flag}' is a global flag: --company is not allowed.");

            return self::FAILURE;
        }
        if ($company !== null && ! in_array($company, $companies->ids(), true)) {
            $this->error("No company with id '{$company}'.");

            return self::FAILURE;
        }

        $to = $state === 'on';
        $from = $flags->setting($flag, $company);
        $where = $company === null ? 'globally' : "for company {$company}";
        $this->line("{$flag} {$where}: currently ".($from ? 'on' : 'off').'.');

        if ($this->option('dry-run')) {
            $this->info('Dry run: it would be set '.($to ? 'on' : 'off').'. Nothing changed.');

            return self::SUCCESS;
        }

        $readBack = $switch($flag, $to, $company)['to'];

        if ($readBack !== $to) {
            $this->error("Read-back failed: {$flag} {$where} is ".($readBack ? 'on' : 'off').'.');

            return self::FAILURE;
        }
        $this->info("Read-back: {$flag} {$where} is now ".($readBack ? 'on' : 'off').'.');
        if ($company !== null && $definition['scope'] === 'global_company') {
            $this->line("{$flag} for company {$company} in effect (the global value AND not kept out): ".($flags->active($flag, $company) ? 'on' : 'off').'.');
        }

        return self::SUCCESS;
    }
}
