<?php

use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\NoCurrentCompany;
use App\Support\Tenancy\RunsInCompany;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutExceptionHandling;

/*
| Jobs carry their company explicitly; any other job runs in no company (setter S2, D3, P-7).
*/

final class ProbeJobRecorder
{
    /** @var list<string|null> */
    public static array $seen = [];
}

final class ProbeCompanyJob implements RunsInCompany, ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public function __construct(public readonly string $company) {}

    public function companyId(): string
    {
        return $this->company;
    }

    public function handle(CurrentCompany $current): void
    {
        ProbeJobRecorder::$seen[] = $current->id();
        ProbeJobRecorder::$seen[] = (string) Membership::query()->count();
    }
}

final class ProbeNoCompanyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public function handle(): void
    {
        Membership::query()->count();
    }
}

beforeEach(fn () => ProbeJobRecorder::$seen = []);

test('a job that carries a company id runs inside that company', function () {
    $a = makeCompany();
    memberOf($a);
    memberOf($a);

    ProbeCompanyJob::dispatch($a->id);

    expect(ProbeJobRecorder::$seen)->toBe([$a->id, '2']);
});

test('a job without a company id fails closed on a scoped query, even when dispatched sync inside a company request', function () {
    Route::middleware(['api', 'auth:sanctum', 'company'])->get('/api/v1/_probe/dispatch', function () {
        ProbeNoCompanyJob::dispatchSync();

        return ['data' => 'unreachable'];
    });
    $a = makeCompany();
    $user = memberOf($a);

    withoutExceptionHandling();
    getJson('/api/v1/_probe/dispatch', actingInCompany($user, $a));
})->throws(NoCurrentCompany::class);

test('a job runs in its own company even when dispatched inside another company', function () {
    $a = makeCompany();
    $b = makeCompany();

    inCompany($a, fn () => ProbeCompanyJob::dispatch($b->id));

    expect(ProbeJobRecorder::$seen[0])->toBe($b->id);
});

test('a job leaves no current company behind', function () {
    $a = makeCompany();

    ProbeCompanyJob::dispatch($a->id);

    expect(app(CurrentCompany::class)->id())->toBeNull();
});
