<?php

use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Support\Tenancy\RunsInCompany;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Event;

/*
| TD-046 (Staging S-03): a suspended company's queued jobs are skipped by WithCompany (setter S2),
| and logged; once the company is active again its jobs run.
*/

final class SuspendedProbe
{
    public static int $runs = 0;
}

final class SuspendedProbeJob implements RunsInCompany, ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public function __construct(public readonly string $company) {}

    public function companyId(): string
    {
        return $this->company;
    }

    public function handle(): void
    {
        SuspendedProbe::$runs++;
    }
}

beforeEach(fn () => SuspendedProbe::$runs = 0);

test('TD-046: a job of a suspended company is skipped and logged; after reactivation it runs', function () {
    $company = makeCompany();
    $company->forceFill(['status' => CompanyStatus::Suspended])->save();
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logs): void {
        $logs[] = $e->message.' '.json_encode($e->context);
    });

    SuspendedProbeJob::dispatch($company->id);

    expect(SuspendedProbe::$runs)->toBe(0)
        ->and(implode("\n", $logs))->toContain('job.skipped')->toContain('company_suspended')->toContain($company->id);

    $company->forceFill(['status' => CompanyStatus::Active])->save();
    SuspendedProbeJob::dispatch($company->id);
    expect(SuspendedProbe::$runs)->toBe(1);
});

test('TD-046: an active company\'s job runs', function () {
    SuspendedProbeJob::dispatch(makeCompany()->id);

    expect(SuspendedProbe::$runs)->toBe(1);
});
