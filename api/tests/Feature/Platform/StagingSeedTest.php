<?php

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Models\SecondFactor;
use App\Domain\Identity\Models\User;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Tenancy\Enums\CompanyStatus;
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

test('a re-run after renames in the app creates nothing and changes no name (CH-007 deploy, ruling B)', function () {
    asStaging();
    expect(Artisan::call('staging:seed'))->toBe(0);

    // What Pedram did on staging, and more: both companies, a project, the co-production's and the
    // pipeline's projects, and the showcase renamed in the app.
    $lumen = Company::query()->where('name', 'Lumen Pictures')->firstOrFail();
    $lumen->update(['name' => 'Itaca Films']);
    Company::query()->where('name', 'Northlight Studio')->firstOrFail()->update(['name' => 'Faro Norte']);
    inCompany($lumen, function (): void {
        Project::query()->where('title', 'Paper Moons')->firstOrFail()->update(['title' => 'Lunas de papel']);
        Project::query()->where('title', 'Night Ferry')->firstOrFail()->update(['title' => 'Ferry nocturno']);
        Project::query()->where('title', 'Copper Sky')->firstOrFail()->update(['title' => 'Cielo de cobre']);
        Showcase::query()->sole()->update(['title' => 'Itaca 2027']);
    });

    expect(Artisan::call('staging:seed'))->toBe(0);
    $output = Artisan::output();
    expect($output)->not->toMatch('/\|\s*[1-9]\d*\s*\|$/m')
        ->and($output)->toContain('Left alone: the project "Paper Moons"')
        ->and($output)->toContain('Left alone: the project "Night Ferry"')
        ->and($output)->toContain('Left alone: the project "Copper Sky"');
    expect(Artisan::call('staging:seed', ['--dry-run' => true]))->toBe(0);
    expect(Artisan::output())->not->toMatch('/\|\s*[1-9]\d*\s*\|$/m');

    expect(seedCounts())->toBe(['users' => 8, 'companies' => 2])
        ->and(Company::query()->orderBy('name')->pluck('name')->all())->toBe(['Faro Norte', 'Itaca Films']);
    inCompany($lumen, function (): void {
        expect(Project::query()->count())->toBe(10)
            ->and(Project::query()->where('title', 'Lunas de papel')->exists())->toBeTrue()
            ->and(Showcase::query()->count())->toBe(1)
            ->and(Showcase::query()->sole()->title)->toBe('Itaca 2027')
            ->and(Greenlight::query()->count())->toBe(1)
            ->and(ProjectCompany::query()->count())->toBe(1);
    });
});

test('a seed owner who owns two companies is refused before anything is added to either', function () {
    asStaging();
    $olivia = User::factory()->create(['email' => 'olivia@example.test']);
    addMember(makeCompany(['name' => 'One']), $olivia, 'owner');
    addMember(makeCompany(['name' => 'Two']), $olivia, 'owner');

    expect(fn () => Artisan::call('staging:seed'))->toThrow(RuntimeException::class, 'olivia@example.test owns 2 companies');
    expect(Company::query()->count())->toBe(2)
        ->and(Project::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('a seed company suspended by a platform admin is still the seed company: a re-run creates no second one', function () {
    asStaging();
    expect(Artisan::call('staging:seed'))->toBe(0);
    $lumen = Company::query()->where('name', 'Lumen Pictures')->firstOrFail();
    $lumen->update(['status' => CompanyStatus::Suspended]);

    expect(Artisan::call('staging:seed'))->toBe(0);
    expect(Artisan::output())->not->toMatch('/\|\s*[1-9]\d*\s*\|$/m');
    expect(seedCounts())->toBe(['users' => 8, 'companies' => 2])
        ->and($lumen->refresh()->status)->toBe(CompanyStatus::Suspended);
});
