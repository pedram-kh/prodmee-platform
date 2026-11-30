<?php

use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Services\PartnerCodes;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| CH-009 F11 (Pedram 2026-11-30): a project's production type, Proprietary, Co-production or
| Service. b: set on create and edit by whoever edits the project; a partner with edit may not
| change it (like origin). c: the filter that replaced the co-production one (old links mapped).
| e: inviting a partner offers to set Co-production, never silently; removing one never changes it.
| f: internal people and partners see it; never an external, never a public page. a: the command.
*/

/** The type as stored. */
function typeOf(Project $project): string
{
    return inCompany($project->company_id, fn () => Project::query()->withTrashed()->findOrFail($project->id)->production_type);
}

test('a new project is Proprietary unless set; owners, admins and members who edit set it', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);

    $plain = postJson('/api/v1/projects', ['title' => 'A', 'format' => ['code' => 'film']], $headers)->assertCreated();
    expect($plain->json('data.productionType'))->toBe('proprietary');
    $service = postJson('/api/v1/projects', ['title' => 'B', 'format' => ['code' => 'film'], 'productionType' => 'service'], $headers)->assertCreated();
    expect($service->json('data.productionType'))->toBe('service');

    $id = jsonString($plain, 'data.id');
    patchJson("/api/v1/projects/{$id}", ['productionType' => 'coproduction'], $headers)->assertOk()->assertJsonPath('data.productionType', 'coproduction');
    patchJson("/api/v1/projects/{$id}", ['productionType' => 'other'], $headers)->assertUnprocessable()->assertJsonValidationErrors('productionType', 'error.fields');

    $log = getJson('/api/v1/company/activity', $headers)->collect('data')->firstWhere('event', 'project.updated');
    expect(data_get($log, 'properties.fields'))->toBe(['production_type']);
});

test('b: a partner with edit sees it but may not change it (422, nothing written)', function () {
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany(['name' => 'Beta']);
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme, ['title' => 'Border', 'production_type' => 'coproduction']);
    makePartnership($project, $beta, 'edit');
    $headers = actingInCompany($bea, $beta);

    getJson("/api/v1/projects/{$project->id}", $headers)->assertOk()->assertJsonPath('data.productionType', 'coproduction');
    patchJson("/api/v1/projects/{$project->id}", ['title' => 'X', 'productionType' => 'service'], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('productionType', 'error.fields');

    expect(typeOf($project))->toBe('coproduction')
        ->and(inCompany($acme, fn () => Project::query()->findOrFail($project->id)->title))->toBe('Border');
});

test('f: an external never receives it; a public share page and a showcase never carry it', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['title' => 'Border', 'production_type' => 'service', 'people' => [$external]]);

    $headers = actingInCompany($external, $company);
    getJson("/api/v1/projects/{$project->id}", $headers)->assertOk()->assertJsonPath('data.productionType', null);
    expect(getJson('/api/v1/projects', $headers)->json('data.0.productionType'))->toBeNull();

    [, $token] = makeShareLink($project);
    $share = getJson("/api/v1/public/share/{$token}")->assertOk();
    [, $showcaseToken] = makeShowcase($company, [$project]);
    $showcase = getJson("/api/v1/public/showcase/{$showcaseToken}")->assertOk();
    $inShowcase = getJson("/api/v1/public/showcase/{$showcaseToken}/projects/{$project->id}")->assertOk();
    foreach ([$share->getContent(), $showcase->getContent(), $inShowcase->getContent()] as $body) {
        expect($body)->not->toContain('productionType')
            ->and($body)->not->toContain('production_type')
            ->and($body)->not->toContain('"service"');
    }
});

test('c: filter[prodType] lists each type; an old filter[coprod]=yes|no is read as coproduction|proprietary', function () {
    $company = makeCompany();
    $headers = actingInCompany(memberOf($company, 'owner'), $company);
    makeProject($company, ['title' => 'Own']);
    makeProject($company, ['title' => 'Co', 'production_type' => 'coproduction']);
    makeProject($company, ['title' => 'For hire', 'production_type' => 'service']);
    $titles = fn (string $query) => getJson('/api/v1/projects?'.$query, $headers)->assertOk()->collect('data')->pluck('title')->sort()->values()->all();

    expect($titles('filter[prodType]=proprietary'))->toBe(['Own'])
        ->and($titles('filter[prodType]=coproduction'))->toBe(['Co'])
        ->and($titles('filter[prodType]=service'))->toBe(['For hire'])
        ->and($titles('filter[coprod]=yes'))->toBe(['Co'])
        ->and($titles('filter[coprod]=no'))->toBe(['Own'])
        ->and($titles(''))->toBe(['Co', 'For hire', 'Own']);
    getJson('/api/v1/projects?filter[prodType]=other', $headers)->assertUnprocessable();
});

test('e: inviting a partner with setCoproduction makes a Proprietary project Co-production; without it, nothing changes', function () {
    $acme = makeCompany(['name' => 'Acme']);
    $ana = memberOf($acme, 'owner');
    $headers = actingInCompany($ana, $acme);
    $code = function (): string {
        $partner = makeCompany();
        $owner = memberOf($partner, 'owner');

        return inCompany($partner, fn () => app(PartnerCodes::class)->rotate($owner->id));
    };
    $ticked = makeProject($acme, ['title' => 'Ticked']);
    $unticked = makeProject($acme, ['title' => 'Unticked']);
    $service = makeProject($acme, ['title' => 'Service', 'production_type' => 'service']);

    postJson("/api/v1/projects/{$ticked->id}/partners", ['code' => $code(), 'access' => 'read', 'setCoproduction' => true], $headers)->assertCreated();
    postJson("/api/v1/projects/{$unticked->id}/partners", ['code' => $code(), 'access' => 'read', 'setCoproduction' => false], $headers)->assertCreated();
    postJson("/api/v1/projects/{$service->id}/partners", ['code' => $code(), 'access' => 'read', 'setCoproduction' => true], $headers)->assertCreated();

    expect(typeOf($ticked))->toBe('coproduction')
        ->and(typeOf($unticked))->toBe('proprietary')
        ->and(typeOf($service))->toBe('service');
});

test('e: removing a partner never changes the type', function () {
    $acme = makeCompany();
    $headers = actingInCompany(memberOf($acme, 'owner'), $acme);
    $project = makeProject($acme, ['title' => 'Co', 'production_type' => 'coproduction']);
    $row = makePartnership($project, makeCompany());

    deleteJson("/api/v1/projects/{$project->id}/partners/{$row->id}", [], $headers)->assertOk();

    expect(typeOf($project))->toBe('coproduction');
});

test('a: the command sets Co-production on shared Proprietary projects only; the dry run writes nothing; again changes nothing', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $shared = makeProject($acme, ['title' => 'Shared']);
    makePartnership($shared, $beta);
    $archived = makeProject($acme, ['title' => 'Shared, archived']);
    makePartnership($archived, $beta);
    inCompany($acme, fn () => Project::query()->findOrFail($archived->id)->delete());
    $invited = makeProject($acme, ['title' => 'Invited only']);
    makePartnership($invited, $beta, 'read', 'invited');
    $serviceShared = makeProject($acme, ['title' => 'Service, shared', 'production_type' => 'service']);
    makePartnership($serviceShared, $beta);
    $alone = makeProject($beta, ['title' => 'Alone']);

    expect(Artisan::call('projects:production-type', ['--dry-run' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('[dry-run] would set Co-production on 2 project(s) in 1 company(ies); nothing changed.')
        ->and(typeOf($shared))->toBe('proprietary');

    expect(Artisan::call('projects:production-type'))->toBe(0)
        ->and(Artisan::output())->toContain('set Co-production on 2 project(s) in 1 company(ies).');
    expect([typeOf($shared), typeOf($archived), typeOf($invited), typeOf($serviceShared), typeOf($alone)])
        ->toBe(['coproduction', 'coproduction', 'proprietary', 'service', 'proprietary']);

    expect(Artisan::call('projects:production-type'))->toBe(0)
        ->and(Artisan::output())->toContain('set Co-production on 0 project(s) in 0 company(ies).');
});

test('a: --limit stops after that many projects', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    foreach (['A', 'B', 'C'] as $t) {
        makePartnership(makeProject($acme, ['title' => $t]), $beta);
    }

    Artisan::call('projects:production-type', ['--limit' => 2]);
    expect(Artisan::output())->toContain('set Co-production on 2 project(s)');
    Artisan::call('projects:production-type');
    expect(Artisan::output())->toContain('set Co-production on 1 project(s)');
});
