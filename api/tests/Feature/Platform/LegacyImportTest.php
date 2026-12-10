<?php

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Sicala\Usage\Budget;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectShareLink;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Slate\Services\ShareTokens;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\getJson;

/*
| LEGACY-01: `legacy:import`. Every test builds a small made-up export in a temporary folder outside
| the repository (never real data): every imported table, every value map, every ruling (Q1–Q11),
| the dry run, the re-run, the resume after a failure, and the refusals.
*/

beforeEach(function () {
    asLocal();
    Mail::fake();
    Queue::fake();
    Notification::fake();
});

test('the whole made-up export is imported with every value map and ruling; no mail, no job, no notification', function () {
    [$code, $out] = legacyImport(legacyExport());

    expect($code)->toBe(0)->and($out)->toContain('Failed: 0.')
        ->and($out)->toContain('coproduction 1 (origin external), proprietary 2 (origin internal)');
    $company = importedCompany();
    expect($company->name)->toBe('Ítaca Films');

    // Q7: the admin on the most projects owns; the other admin is admin. Q9: never signed in = invited account, active membership.
    $roles = inCompany($company, fn () => Membership::query()->get()->mapWithKeys(fn (Membership $m) => [User::query()->find($m->user_id)?->email => [$m->role->value, $m->status->value]])->all());
    expect($roles)->toBe([
        'ana@example.test' => ['owner', 'active'], 'bea@example.test' => ['admin', 'active'],
        'carl@example.test' => ['member', 'active'], 'dina@example.test' => ['member', 'active'],
    ]);
    expect(User::query()->where('email', 'dina@example.test')->value('status'))->toBe(UserStatus::Invited)
        ->and(User::query()->where('email', 'carl@example.test')->value('status'))->toBe(UserStatus::Active);

    inCompany($company, function () {
        $costa = Project::query()->findOrFail(legacyNew('projects', 10));
        $faro = Project::query()->findOrFail(legacyNew('projects', 11));
        $norte = Project::query()->findOrFail(legacyNew('projects', 12));
        // Value maps: stage, format, genre, origin, tier.
        expect([$costa->stage, $costa->format, $costa->genre, $costa->origin, $costa->budget_tier])->toBe(['development', 'series', 'horror', 'internal', '1_3m'])
            ->and([$faro->stage, $faro->format, $faro->origin, $faro->budget_tier])->toBe(['production', 'film', 'external', '20m_plus'])
            ->and([$norte->stage, $norte->origin, $norte->budget_tier, $norte->format])->toBe(['delivered', 'internal', null, null]);
        // Ruling R5 (LEGACY-02): production type from origin; origin itself stays as imported.
        expect([$costa->production_type, $faro->production_type, $norte->production_type])->toBe(['proprietary', 'coproduction', 'proprietary']);
        // Q3: one company genre per distinct unmatched value (case ignored); an unmatched format too.
        expect(DB::table('company_project_genres')->count())->toBe(1)
            ->and($faro->genre_option_id)->not->toBeNull()->toBe($norte->genre_option_id)
            ->and($norte->format_option_id)->not->toBeNull();
        // Q4: the logline is cut at 600; the whole text is in the notes, marked.
        expect(mb_strlen((string) $costa->logline))->toBe(600)
            ->and((string) $costa->notes)->toStartWith('Old notes')->toContain('Full logline from the old Prodmee')->toContain(trim(str_repeat('Una historia larga. ', 35)));
        expect($costa->stage_changed_at->format('Y-m-d H:i'))->toBe('2025-04-01 09:00');
        // Share token kept (hash), documents not shared.
        $link = ProjectShareLink::query()->where('project_id', $costa->id)->sole();
        expect($link->token_hash)->toBe(ShareTokens::hash('shr_'.str_repeat('a1B2', 6)))->and($link->share_documents)->toBeFalse();
        expect(ProjectShareLink::query()->count())->toBe(1);
        // Showcase: share_docs to share_documents; its projects in order.
        $showcase = Showcase::query()->sole();
        expect($showcase->share_documents)->toBeTrue()
            ->and(DB::table('showcase_projects')->where('showcase_id', $showcase->id)->orderBy('position')->pluck('project_id')->all())->toBe([$costa->id, $faro->id]);
        // Members, checklist, comments, pitches.
        expect(DB::table('project_members')->count())->toBe(6)
            ->and(DB::table('project_checklist_items')->where('item_key', 'dev_deck')->value('done'))->toBeTrue()
            ->and(DB::table('project_comments')->whereNull('author_id')->value('author_name'))->toBe('Guest')
            ->and(DB::table('project_comments')->whereNotNull('author_id')->value('author_name'))->toBeNull()
            ->and(DB::table('pitches')->value('status'))->toBe('negotiation')
            ->and(DB::table('pitches')->value('next_step'))->toBe('Call');
        // Files: metadata only, pending; the current cover only; unknown types left out (Q5: DOCX, XLSX, MOV go in).
        $files = CompanyFile::query()->get();
        expect($files->count())->toBe(5)
            ->and($files->pluck('status')->map->value->unique()->all())->toBe(['pending'])
            ->and($costa->cover_file_id)->toBeNull()
            ->and(CompanyFile::query()->findOrFail(legacyNew('project_files', 101))->meta['context'] ?? null)->toBe(['project' => $costa->id])
            ->and(DB::table('project_documents')->orderBy('collection')->pluck('collection')->all())->toBe(['budget', 'general', 'general', 'scripts']);
        // Q10, Q11: usage kept as `legacy`, never counted toward a cap; the personal table is not filled.
        expect(DB::table('company_usage_events')->where('key_source', 'legacy')->orderBy('cost_micros')->pluck('cost_micros')->all())->toBe([12_345, 1_500_000])
            ->and(app(Budget::class)->spentMicros(Scope::company(User::query()->where('email', 'ana@example.test')->sole()->id, importedCompany()->id, 'owner')))->toBe(0)
            ->and(DB::table('user_usage_events')->count())->toBe(0);
    });
    // Q8: no invitation imported.
    expect(DB::table('invitations')->count())->toBe(0);

    // The report: counts, codes and old ids only.
    expect($out)->toContain('not imported (ruling Q8): 1 of active users, 1 open')
        ->and($out)->toContain('Loglines cut at 600 (ruling Q4) (1)')
        ->and($out)->toContain('old project #10: cut at 600')
        ->and($out)->toContain('Company genres from old values (ruling Q3) (1)')
        ->and($out)->toContain('"Cine negro": 2 project(s)')
        ->and($out)->toContain('old file #104 (mmbx, old type ): a type the platform does not take (ruling Q5)')
        ->and($out)->toContain("old file #100 (jpg): an earlier cover, not the project's current one")
        ->and($out)->toContain('old file #103 (docx)')
        ->and($out)->toContain('key_source legacy (never counted toward a cap)');
    // Never a name, email, title or file name.
    foreach (['Ana Owner', 'carl@example.test', 'Guion.pdf', 'Costa', 'Plataforma Uno'] as $value) {
        expect(str_contains($out, $value))->toBeFalse();
    }

    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
    Notification::assertNothingSent();
});

test('a pending imported file is never listed and its cover shows no picture', function () {
    legacyImport(legacyExport());
    $company = importedCompany();
    $owner = User::query()->where('email', 'ana@example.test')->sole();
    $headers = actingInCompany($owner, $company);
    $costa = legacyNew('projects', 10);

    $documents = getJson("/api/v1/projects/{$costa}/documents", $headers)->assertOk();
    expect(json_encode($documents->json('data')))->not->toContain(legacyNew('project_files', 102));
    $project = getJson("/api/v1/projects/{$costa}", $headers)->assertOk();
    expect($project->json('data.cover'))->toBeNull();
});

test('--dry-run writes nothing: every table has the same rows before and after', function () {
    $before = tableCounts();
    [$code, $out] = legacyImport(legacyExport(), ['--dry-run' => true]);

    expect($code)->toBe(0)->and($out)->toContain('DRY RUN')->and($out)->toContain('Dry run: rolled back.')
        ->and($out)->toMatch('/\| projects\s*\| 3\s*\| 3\s*\|/')
        ->and(tableCounts())->toBe($before);
});

test('a second run imports nothing and skips every mapped row', function () {
    $source = legacyExport();
    legacyImport($source);
    $after = tableCounts();

    [$code, $out] = legacyImport($source);
    expect($code)->toBe(0)->and(tableCounts())->toBe($after)
        ->and($out)->toMatch('/\| projects\s*\| 3\s*\| 0\s*\| 3\s*\|/')
        ->and($out)->toMatch('/\| users\s*\| 4\s*\| 0\s*\| 4\s*\|/')
        ->and($out)->toMatch('/\| files\s*\| 7\s*\| 0\s*\| 5\s*\|/');
});

test('a failed row is listed with a reason and exits 1; after the export is fixed the run resumes with that row only', function () {
    $rows = legacyRows();
    $rows['project_files'][2]['s3_key'] = 'projects/99/script/x.pdf';
    $rows['pitches'][0]['status'] = 'unknown';
    $source = legacyExport($rows);

    [$code, $out] = legacyImport($source);
    expect($code)->toBe(1)->and($out)->toContain('Failed: 2.')
        ->and($out)->toContain('files #102: its storage key is not under its own project and slot (TD-030)')
        ->and($out)->toContain('pitches #1: unknown status');
    $partial = tableCounts();

    $fixed = legacyExport();
    [$code, $out] = legacyImport($fixed);
    expect($code)->toBe(0)
        ->and($out)->toMatch('/\| files\s*\| 7\s*\| 1\s*\| 4\s*\| 2\s*\|/')
        ->and($out)->toMatch('/\| pitches\s*\| 1\s*\| 1\s*\| 0\s*\|/')
        ->and(tableCounts()['company_files'] - $partial['company_files'])->toBe(1);
});

test('--limit stops each entity early and a later run continues; --only runs only those entities', function () {
    $source = legacyExport();
    [$code, $out] = legacyImport($source, ['--only' => 'users,projects', '--limit' => '2']);
    expect($code)->toBe(0)->and($out)->toContain('not reached (--limit)')
        ->and(inCompany(importedCompany(), fn () => Project::query()->count()))->toBe(2)
        ->and(DB::table('buyers')->count())->toBe(0);

    [$code] = legacyImport($source);
    expect($code)->toBe(0)->and(inCompany(importedCompany(), fn () => Project::query()->count()))->toBe(3);
});

test('--company-name names the company; an account with the same email is matched, never changed', function () {
    $existing = User::factory()->create(['email' => 'carl@example.test', 'name' => 'Already Here']);
    [$code, $out] = legacyImport(legacyExport(), ['--company-name' => 'Otra']);

    expect($code)->toBe(0)->and(importedCompany()->name)->toBe('Otra')
        ->and($existing->fresh()?->name)->toBe('Already Here')
        ->and($out)->toContain('old user #3: an account with this email already existed');
});

test('the manifest lists every imported file with its old and new keys, outside any repository', function () {
    $manifest = sys_get_temp_dir().'/legacy-manifest-'.bin2hex(random_bytes(4)).'.json';
    [$code] = legacyImport(legacyExport(), ['--manifest' => $manifest]);

    expect($code)->toBe(0)->and(fileperms($manifest) & 0777)->toBe(0600);
    /** @var array{files: list<array<string, mixed>>} $body */
    $body = json_decode((string) file_get_contents($manifest), true, 8, JSON_THROW_ON_ERROR);
    expect($body['files'])->toHaveCount(5)
        ->and($body['files'][0])->toHaveKeys(['file_id', 'legacy_key', 'target_key', 'declared_type', 'legacy_size'])
        ->and($body['files'][0]['target_key'])->toBeString()->toStartWith('incoming/company-files/'.importedCompany()->id.'/');
    unlink($manifest);

    [$code, $out] = legacyImport(legacyExport(), ['--manifest' => base_path('storage/manifest.json')]);
    expect($code)->toBe(1)->and($out)->toContain('inside a git repository');
});

test('it refuses outside local and production, and writes nothing', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);
    [$code, $out] = legacyImport(legacyExport());

    expect($code)->toBe(1)->and($out)->toContain('runs only in the local and production')->and(Company::query()->count())->toBe(0);
})->with(['testing', 'staging']);

test('it refuses a database holding a company it did not create', function () {
    makeCompany();
    [$code, $out] = legacyImport(legacyExport());

    expect($code)->toBe(1)->and($out)->toContain('a company this import did not create')->and(Company::query()->count())->toBe(1);
});

/** The same made-up export under another date suffix (a fresh export, A3). */
function legacyExportAt(string $suffix): string
{
    $dir = legacyExport();
    foreach (glob($dir.'/*.json') ?: [] as $file) {
        rename($file, str_replace(LEGACY_SUFFIX, $suffix, $file));
    }

    return $dir;
}

test('A3: a fresh export is never imported on top of an earlier import; nothing is written', function () {
    expect(legacyImport(legacyExport())[0])->toBe(0);
    $before = tableCounts();

    [$code, $out] = legacyImport(legacyExportAt('202612200800'));

    expect($code)->toBe(1)->and($out)->toContain('holds the import of export '.LEGACY_SUFFIX.', not 202612200800')->toContain('clean start')
        ->and(tableCounts())->toBe($before);
});

test('A3: a database used since the import refuses a re-run of the same export', function (string $use) {
    expect(legacyImport(legacyExport())[0])->toBe(0);
    $company = importedCompany();
    match ($use) {
        'a sign-in' => User::query()->where('email', 'carl@example.test')->firstOrFail()->createToken('web'),
        'a new project' => makeProject($company),
        'activity' => inCompany($company, fn () => app(Activity::class)->company(ActivityEvent::ProjectCreated, null)),
        default => throw new LogicException($use),
    };
    $before = tableCounts();

    [$code, $out] = legacyImport(legacyExport());

    expect($code)->toBe(1)->and($out)->toContain('has been used since the import')->and(tableCounts())->toBe($before);
})->with(['a sign-in', 'a new project', 'activity']);

test('A3, every way but one: the same export on an unused database resumes', function () {
    expect(legacyImport(legacyExport())[0])->toBe(0);
    // The platform admin signing in is not a member of the import company: not a sign of use.
    User::factory()->create()->createToken('web');

    expect(legacyImport(legacyExport())[0])->toBe(0);
});

test('Q1: it refuses an export holding a table with secrets, names the file and never opens it', function (string $table) {
    [$code, $out] = legacyImport(legacyExport(null, ["{$table}_".LEGACY_SUFFIX.'.json' => 'not json at all']));

    expect($code)->toBe(1)->and($out)->toContain('tables with secrets')->toContain("{$table}_".LEGACY_SUFFIX.'.json')
        ->and(Company::query()->count())->toBe(0);
})->with(['app_settings', 'sessions', 'personal_access_tokens', 'login_codes', 'password_reset_tokens']);

test('it refuses a source inside a repository, a missing source, an unknown file, two exports and a missing table', function () {
    expect(legacyImport(base_path('tests'))[1])->toContain('inside a git repository');
    expect(Artisan::call('legacy:import'))->toBe(1)->and(Artisan::output())->toContain('--source is required');
    expect(legacyImport('/no/such/folder')[1])->toContain('does not exist');
    expect(legacyImport(legacyExport(null, ['mystery_'.LEGACY_SUFFIX.'.json' => '{}']))[1])->toContain('files this import does not know: mystery_');
    expect(legacyImport(legacyExport(null, ['jobs_202601010000.json' => '{}']))[1])->toContain('exactly one export');
    $rows = legacyRows();
    unset($rows['pitches']);
    expect(legacyImport(legacyExport($rows))[1])->toContain('missing tables: pitches');
    expect(Company::query()->count())->toBe(0);
});

test('Q7: two active admins on the same number of projects refuse the run; --only without the company refuses', function () {
    $rows = legacyRows();
    $rows['project_user'][] = ['id' => 7, 'project_id' => 11, 'user_id' => 2, 'relation' => 'member'];
    $rows['project_user'][] = ['id' => 8, 'project_id' => 12, 'user_id' => 2, 'relation' => 'member'];
    expect(legacyImport(legacyExport($rows))[1])->toContain('the owner cannot be chosen');

    expect(legacyImport(legacyExport(), ['--only' => 'projects'])[1])->toContain('run --only=users first');
    expect(legacyImport(legacyExport(), ['--only' => 'nonsense'])[1])->toContain('--only takes');
    expect(legacyImport(legacyExport(), ['--limit' => '0'])[1])->toContain('--limit must be');
    expect(Company::query()->count())->toBe(0);
});
