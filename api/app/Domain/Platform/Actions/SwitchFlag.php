<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Flags;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turns a registered flag on or off and reads it back (P1-05 `feature:set`; shared with the admin
 * console in P1-07, D4). The change and its record are one transaction: `flag.changed` on the
 * platform for a global flag; inside the company (tenancy.md S3 for the command, S6 for the
 * console) for a company flag, and also on the platform when a platform admin switched it.
 *
 * @return array{from: bool, to: bool} the value before, and the value read back after
 */
final class SwitchFlag
{
    public function __construct(private readonly Flags $flags, private readonly Activity $activity, private readonly CurrentCompany $current) {}

    /** @return array{from: bool, to: bool} */
    public function __invoke(string $flag, bool $to, ?string $companyId, ?string $actorId = null): array
    {
        // CH-012: a `global_company` flag's company switch is the company's own setting (kept out or not).
        $from = $this->flags->setting($flag, $companyId);
        $readBack = DB::transaction(function () use ($flag, $to, $from, $companyId, $actorId): bool {
            $readBack = $this->flags->set($flag, $to, $companyId);
            $properties = ['flag' => $flag, 'from' => $from, 'to' => $readBack];
            if ($companyId === null) {
                $this->activity->platform(ActivityEvent::FlagChanged, $actorId, 'flag', null, $properties);
            } else {
                $this->current->runAs($companyId, fn () => $this->activity->company(ActivityEvent::FlagChanged, $actorId, 'flag', null, $properties));
                if ($actorId !== null) {
                    $this->activity->platform(ActivityEvent::FlagChanged, $actorId, 'company', $companyId, $properties);
                }
            }

            return $readBack;
        });
        Log::info('flag.changed', ['flag' => $flag, 'company_id' => $companyId, 'from' => $from, 'to' => $readBack, 'actor_id' => $actorId]);

        return ['from' => $from, 'to' => $readBack];
    }
}
