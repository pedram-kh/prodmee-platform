<?php

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Models\SecondFactor;
use App\Domain\Identity\Models\User;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Tenancy\Models\Company;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Artisan;

/*
| Staging S-02: `staging:seed`. Staging only; fictional; `--dry-run` writes nothing; a second run
| creates nothing; no platform admin and no second-factor enrolment (R6d).
*/

function asStaging(): void
{
    app()->detectEnvironment(fn () => 'staging');
}

/** @return array{users: int, companies: int} */
function seedCounts(): array
{
    return ['users' => User::query()->count(), 'companies' => Company::query()->count()];
}

/** @param  Closure(): void  $callback */
function inLumen(Closure $callback): void
{
    $lumen = Company::query()->where('name', 'Lumen Pictures')->firstOrFail();
    app(CurrentCompany::class)->runAs($lumen->id, $callback);
}

test('it refuses unless APP_ENV is staging, and writes nothing', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);

    expect(Artisan::call('staging:seed'))->toBe(1)
        ->and(Artisan::output())->toContain('runs only when APP_ENV=staging')
        ->and(seedCounts())->toBe(['users' => 0, 'companies' => 0]);
})->with(['testing', 'local', 'production']);

test('--dry-run prints what would be created and writes nothing', function () {
    asStaging();

    expect(Artisan::call('staging:seed', ['--dry-run' => true]))->toBe(0);
    $output = Artisan::output();

    expect(seedCounts())->toBe(['users' => 0, 'companies' => 0])
        ->and($output)->toContain('Dry run: nothing written')
        ->and($output)->toMatch('/accounts\s*\|\s*8\b/')
        ->and($output)->toMatch('/companies\s*\|\s*2\b/')
        ->and($output)->toMatch('/projects\s*\|\s*10\b/');
});

test('it seeds two companies, eight people, ten projects over the eight stages with covers, a co-production, a pipeline at Quadrant and a showcase; a second run adds nothing', function () {
    asStaging();

    expect(Artisan::call('staging:seed'))->toBe(0);
    $first = Artisan::output();

    expect(seedCounts())->toBe(['users' => 8, 'companies' => 2])
        ->and($first)->toMatch('/projects\s*\|\s*10\b/');
    // The table says exactly what was made.
    foreach (['accounts' => 8, 'companies' => 2, 'memberships' => 8, 'committee seats' => 3, 'projects' => 10, 'stage moves' => 9, 'people on projects' => 10, 'covers' => 10, 'co-productions' => 1, 'greenlight pipelines' => 1, 'showcases' => 1] as $item => $n) {
        expect($first)->toMatch('/\| '.preg_quote($item, '/').'\s*\|\s*'.$n.'\s*\|/');
    }

    inLumen(function () {
        $stages = Project::query()->pluck('stage')->unique()->sort()->values()->all();
        expect(Project::query()->count())->toBe(10)
            ->and($stages)->toEqualCanonicalizing((array) config('prodmee.slate.stages'))
            // Every cover through the real upload path, processed by the (sync) worker.
            ->and(Project::query()->whereNull('cover_file_id')->count())->toBe(0)
            ->and(ProjectCompany::query()->where('status', 'active')->count())->toBe(1)
            ->and(Greenlight::query()->sole()->stage)->toBe('quadrant')
            ->and(Showcase::query()->count())->toBe(1);
    });

    // Idempotent: a second run, and a dry run after it, create nothing.
    expect(Artisan::call('staging:seed'))->toBe(0);
    expect(Artisan::output())->not->toMatch('/\|\s*[1-9]\d*\s*\|$/m');
    expect(Artisan::call('staging:seed', ['--dry-run' => true]))->toBe(0);
    expect(Artisan::output())->not->toMatch('/\|\s*[1-9]\d*\s*\|$/m');
    expect(seedCounts())->toBe(['users' => 8, 'companies' => 2]);
    inLumen(function (): void {
        expect(Project::query()->count())->toBe(10);
    });
});

test('only @example.test addresses, no platform admin, no second-factor enrolment (R6d)', function () {
    asStaging();
    Artisan::call('staging:seed');

    expect(User::query()->pluck('email')->reject(fn (string $e) => str_ends_with($e, '@example.test'))->all())->toBe([])
        ->and(User::query()->where('platform_role', '!=', PlatformRole::None->value)->count())->toBe(0)
        ->and(SecondFactor::query()->count())->toBe(0);
});
