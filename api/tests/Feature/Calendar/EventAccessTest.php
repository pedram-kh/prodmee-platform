<?php

use App\Domain\Identity\Models\User;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Sicala\Tools\ListEventsTool;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| CH-010 K1, P2 = A, T7. A personal event (no project) is seen only by its creator and its invitees:
| not by owners, not by admins, not in the company activity log, not by Sícala for anyone else. A
| project event is seen by whoever sees the project and by its invitees. Never an external or a
| partner company's people (403).
*/

test('K1: a personal event is seen by its creator and its invitees only, never by owners or admins', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $other = memberOf($company);
    $event = makeEvent($company, ['title' => 'Dentist', 'creator' => $mia, 'invitees' => [$leo]]);

    expect(eventTitles($mia, $company))->toBe(['Dentist'])
        ->and(eventTitles($leo, $company))->toBe(['Dentist']);
    foreach ([$owner, $admin, $other] as $person) {
        expect(eventTitles($person, $company))->toBe([]);
        app('auth')->forgetGuards();
        getJson("/api/v1/events/{$event->id}", actingInCompany($person, $company))->assertNotFound();
    }
});

test('K1: nobody but its creator changes a personal event; an invitee reads it only; an owner gets 404', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $event = makeEvent($company, ['title' => 'Dentist', 'creator' => $mia, 'invitees' => [$leo]]);

    patchJson("/api/v1/events/{$event->id}", ['title' => 'X'], actingInCompany($leo, $company))->assertForbidden();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/events/{$event->id}", [], actingInCompany($leo, $company))->assertForbidden();
    app('auth')->forgetGuards();
    patchJson("/api/v1/events/{$event->id}", ['title' => 'X'], actingInCompany($owner, $company))->assertNotFound();
    app('auth')->forgetGuards();
    putJson("/api/v1/events/{$event->id}/invitees", ['invitees' => [$owner->id]], actingInCompany($owner, $company))->assertNotFound();
    app('auth')->forgetGuards();
    patchJson("/api/v1/events/{$event->id}", ['title' => 'Dentist, 10:30'], actingInCompany($mia, $company))->assertOk()->assertJsonPath('data.title', 'Dentist, 10:30');
});

test('K1: a personal event never reaches the company activity log; a project event does', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$mia, $leo]]);
    $h = actingInCompany($mia, $company);

    $personal = jsonString(postJson('/api/v1/events', ['title' => 'Dentist', 'allDay' => true, 'startsOn' => '2027-03-10', 'invitees' => [$leo->id]], $h)->assertCreated(), 'data.id');
    patchJson("/api/v1/events/{$personal}", ['title' => 'Dentist 2'], $h)->assertOk();
    putJson("/api/v1/events/{$personal}/invitees", ['invitees' => []], $h)->assertOk();
    deleteJson("/api/v1/events/{$personal}", [], $h)->assertNoContent();
    $shoot = jsonString(postJson('/api/v1/events', ['title' => 'Shoot day', 'type' => 'shoot', 'projectId' => $project->id, 'allDay' => true, 'startsOn' => '2027-03-11'], $h)->assertCreated(), 'data.id');

    app('auth')->forgetGuards();
    $rows = getJson('/api/v1/company/activity', actingInCompany($owner, $company))->assertOk()->collect('data');
    $events = $rows->filter(fn ($r) => is_string($e = data_get($r, 'event')) && str_starts_with($e, 'event.'));
    expect($events->pluck('event')->all())->toBe(['event.created'])
        ->and($events->pluck('subject.id')->all())->toBe([$shoot])
        ->and($rows->pluck('subject.id')->all())->not->toContain($personal);
});

test('K1: Sícala lists a personal event only for its creator and invitees', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    makeEvent($company, ['title' => 'Dentist', 'creator' => $mia, 'starts_on' => '2027-03-10']);
    $args = ['from' => '2027-03-01', 'to' => '2027-03-31'];

    $list = fn (User $user) => data_get(asMemberOf($company, $user, fn () => app(ListEventsTool::class)->run($args, toolContext($user, $company))), 'events.*.title');
    expect($list($mia))->toBe(['Dentist'])
        ->and($list($owner))->toBe([]);
});

test('a project event is seen by who sees the project (directly, through a group, owners, admins) and by invitees', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $on = memberOf($company);
    $viaGroup = memberOf($company);
    $off = memberOf($company);
    $invited = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$on, $invited]]);
    groupOnProject($project, makeGroup($company, 'Mexico', $viaGroup));
    makeEvent($company, ['title' => 'Shoot', 'project' => $project, 'creator' => $on]);

    foreach ([$owner, $on, $viaGroup] as $person) {
        expect(eventTitles($person, $company))->toBe(['Shoot']);
    }
    expect(eventTitles($off, $company))->toBe([]);
});

test('a project event is changed by its creator, owners and admins; another member on the project reads it', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $project = makeProject($company, ['people' => [$mia, $leo]]);
    $event = makeEvent($company, ['title' => 'Shoot', 'project' => $project, 'creator' => $mia]);

    patchJson("/api/v1/events/{$event->id}", ['title' => 'X'], actingInCompany($leo, $company))->assertForbidden();
    app('auth')->forgetGuards();
    patchJson("/api/v1/events/{$event->id}", ['title' => 'Shoot B'], actingInCompany($admin, $company))->assertOk();
    app('auth')->forgetGuards();
    getJson("/api/v1/events/{$event->id}", actingInCompany($leo, $company))->assertOk()->assertJsonPath('data.can.update', false);
});

test('T7: an external, even on the project, is refused every event route (403); a partner sees none', function () {
    $acme = makeCompany();
    $external = memberOf($acme, 'external');
    $project = makeProject($acme, ['people' => [$external]]);
    $event = makeEvent($acme, ['project' => $project]);
    $h = actingInCompany($external, $acme);

    getJson('/api/v1/events?from=2027-03-01&to=2027-03-31', $h)->assertForbidden();
    getJson("/api/v1/events/{$event->id}", $h)->assertForbidden();
    postJson('/api/v1/events', ['title' => 'X', 'allDay' => true, 'startsOn' => '2027-03-10'], $h)->assertForbidden();

    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($project, $beta, 'edit', 'active', [$bea]);
    expect(eventTitles($bea, $beta))->toBe([]);
});

test('another company\'s event is 404; a deleted one too', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $mia = memberOf($acme);
    $event = makeEvent($acme, ['creator' => $mia]);

    getJson("/api/v1/events/{$event->id}", actingInCompany(memberOf($beta, 'owner'), $beta))->assertNotFound();
    inCompany($acme, fn () => Event::query()->findOrFail($event->id)->delete());
    app('auth')->forgetGuards();
    getJson("/api/v1/events/{$event->id}", actingInCompany($mia, $acme))->assertNotFound();
});
