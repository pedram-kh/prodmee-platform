<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Jobs\SendNotificationMail;
use App\Domain\Platform\Mail\NotificationMail;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| A project's people (P2-02, D4, D5, D13): owners and admins add an active member of the company
| and remove people; everyone who sees the project sees its people (never emails); the person
| added is told. Each refusal is "eligible in every way but one".
*/

/** @return list<string> names on the project, in the order they were added */
function peopleNames(Project $project, User $viewer): array
{
    /** @var list<string> */
    return getJson("/api/v1/projects/{$project->id}/people", actingInCompany($viewer, $project->company_id))->assertOk()->collect('data')->pluck('name')->all();
}

/**
 * The company's activity rows, as the owner reads them.
 *
 * @return list<array{event: string, subject: array{label: string|null}|null, person: array{id: string, name: string|null}|null}>
 */
function activityRows(User $viewer, Company $company): array
{
    /** @var list<array{event: string, subject: array{label: string|null}|null, person: array{id: string, name: string|null}|null}> */
    return getJson('/api/v1/company/activity', actingInCompany($viewer, $company))->assertOk()->json('data');
}

beforeEach(fn () => Feature::flushCache());

test('an owner and an admin add an active member; it is recorded and the person is told', function (string $role) {
    $company = makeCompany();
    $manager = memberOf($company, $role);
    $mia = memberOf($company, 'member', ['name' => 'Mia']);
    $project = makeProject($company);

    postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => membershipOf($company, $mia)->id], actingInCompany($manager, $company))
        ->assertOk()->assertJsonPath('data.0', ['id' => $mia->id, 'name' => 'Mia', 'photo' => null, 'external' => false, 'companyId' => $company->id, 'direct' => true, 'via' => []]);

    $row = inCompany($company, fn () => ProjectMember::query()->where('user_id', $mia->id)->sole());
    expect($row->added_by)->toBe($manager->id)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'project.person_added')->sole()->only(['actor_id', 'subject_id', 'properties'])))
        ->toEqual(['actor_id' => $manager->id, 'subject_id' => $project->id, 'properties' => ['person' => $mia->id]])
        ->and(Notification::query()->where('user_id', $mia->id)->sole()->only(['type', 'actor_id', 'about_company_id', 'data']))
        ->toEqual(['type' => 'added_to_project', 'actor_id' => $manager->id, 'about_company_id' => $company->id, 'data' => ['project' => $project->id]]);
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$project->id}", actingInCompany($mia, $company))->assertOk();
})->with(['owner', 'admin']);

test('only owners and admins add and remove people; a member on the project cannot add themselves or others', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $other = memberOf($company);
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$member, $external]]);

    foreach ([$member, $external] as $person) {
        app('auth')->forgetGuards();
        $headers = actingInCompany($person, $company);
        postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => membershipOf($company, $other)->id], $headers)->assertForbidden();
        postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => membershipOf($company, $person)->id], $headers)->assertForbidden();
        deleteJson("/api/v1/projects/{$project->id}/people/{$member->id}", [], $headers)->assertForbidden();
    }

    expect(inCompany($company, fn () => ProjectMember::query()->count()))->toBe(2)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'like', 'project.person_%')->count()))->toBe(0);
});

test('only an active membership of this company, not already on it, can be added (422)', function (string $case) {
    $company = makeCompany();
    $other = makeCompany();
    $owner = memberOf($company, 'owner');
    $project = makeProject($company);
    $on = memberOf($company);
    onProject($project, $on);
    $id = match ($case) {
        'disabled' => membershipOf($company, memberOf($company, 'member', [], 'disabled'))->id,
        'other company' => membershipOf($other, memberOf($other))->id,
        'unknown' => '019a0000-0000-7000-8000-000000000000',
        'already on' => membershipOf($company, $on)->id,
        default => 'mia', // not a uuid
    };

    postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => $id], actingInCompany($owner, $company))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

    expect(inCompany($company, fn () => ProjectMember::query()->count()))->toBe(1)
        ->and(Notification::query()->where('type', 'added_to_project')->count())->toBe(0);
})->with(['disabled', 'other company', 'unknown', 'already on', 'not a uuid']);

test('removing deletes the row and records it; someone not on the project is 404; an archived project is 409', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $project = makeProject($company, ['people' => [$mia]]);
    $headers = actingInCompany($owner, $company);

    deleteJson("/api/v1/projects/{$project->id}/people/{$mia->id}", [], $headers)->assertOk()->assertJsonPath('data', []);
    deleteJson("/api/v1/projects/{$project->id}/people/{$mia->id}", [], $headers)->assertNotFound();
    expect(inCompany($company, fn () => ProjectMember::query()->count()))->toBe(0)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'project.person_removed')->sole()->properties))->toEqual(['person' => $mia->id]);

    inCompany($company, fn () => Project::query()->find($project->id)?->delete());
    postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => membershipOf($company, $mia)->id], $headers)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
});

test('everyone who sees the project sees its people, never an email; people who left are not listed', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga', 'email' => 'olga@example.test']);
    $external = memberOf($company, 'external', ['name' => 'Gus', 'email' => 'gus@example.test']);
    $leaver = memberOf($company, 'member', ['name' => 'Lee']);
    $project = makeProject($company, ['people' => [$owner, $external, $leaver]]);
    postJson('/api/v1/company/leave', [], actingInCompany($leaver, $company))->assertNoContent();
    app('auth')->forgetGuards();

    $response = getJson("/api/v1/projects/{$project->id}/people", actingInCompany($external, $company))->assertOk();
    expect([$response->json('data.0.name'), $response->json('data.0.external'), $response->json('data.1.name'), $response->json('data.1.external'), $response->json('data.2')])
        ->toBe(['Olga', false, 'Gus', true, null])
        ->and((string) $response->getContent())->not->toContain('@example.test');

    // Eligible in every way but being on the project: another external sees nothing.
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$project->id}/people", actingInCompany(memberOf($company, 'external'), $company))->assertNotFound();
});

test('adding a person emails them in their language, only while mail.outbound is on', function () {
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner', ['name' => 'Olga']);
    $mia = memberOf($company, 'member', ['locale' => 'es']);
    $lee = memberOf($company);
    $project = makeProject($company);
    $headers = actingInCompany($owner, $company);

    Feature::for(null)->deactivate('mail.outbound');
    postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => membershipOf($company, $lee)->id], $headers)->assertOk();
    expect(Notification::query()->where('user_id', $lee->id)->sole()->emailed_at)->toBeNull();

    Feature::for(null)->activate('mail.outbound');
    Feature::flushCache();
    Queue::fake();
    postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => membershipOf($company, $mia)->id], $headers)->assertOk();
    $job = null;
    Queue::assertPushed(SendNotificationMail::class, function (SendNotificationMail $j) use (&$job) {
        $job = $j;

        return $j->type === 'added_to_project';
    });
    assert($job instanceof SendNotificationMail);
    Mail::fake();
    app()->call([$job, 'handle']);
    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($mia) {
        $mail->locale('es');

        return $mail->hasTo($mia->email) && str_contains($mail->render(), 'Olga te añadió a un proyecto en Acme');
    });
});

test('the company activity names the person added and removed, read now: still named after they left (walk F3)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga']);
    $mia = memberOf($company, 'member', ['name' => 'Mia']);
    $project = makeProject($company, ['title' => 'La frontera']);

    postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => membershipOf($company, $mia)->id], actingInCompany($owner, $company))->assertOk();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$project->id}/people/{$mia->id}", [], actingInCompany($owner, $company))->assertSuccessful();
    app('auth')->forgetGuards();
    postJson('/api/v1/company/leave', [], actingInCompany($mia, $company))->assertNoContent();
    app('auth')->forgetGuards();

    $rows = activityRows($owner, $company);
    $named = [];
    foreach ($rows as $r) {
        if (str_starts_with($r['event'], 'project.person_')) {
            $named[$r['event']] = [$r['subject']['label'] ?? null, $r['person']];
        }
    }
    expect($named)->toEqual([
        'project.person_added' => ['La frontera', ['id' => $mia->id, 'name' => 'Mia']],
        'project.person_removed' => ['La frontera', ['id' => $mia->id, 'name' => 'Mia']],
    ])
        // A row about no person (here member.left) has none.
        ->and(array_values(array_filter($rows, fn (array $r) => $r['event'] === 'member.left'))[0] ?? [])->toHaveKey('person', null);
});
