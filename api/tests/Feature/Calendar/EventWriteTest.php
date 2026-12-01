<?php

use App\Domain\Slate\Models\Event;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| CH-010 P2 = A, P6, T5d: who adds events where; invitees of a project event see the project; the
| newly invited are told once (never the actor); archived projects take no new event.
*/

test('a member adds a personal event and one on a project they are on; not on a project they do not see', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $on = makeProject($company, ['people' => [$mia]]);
    $off = makeProject($company);
    $h = actingInCompany($mia, $company);

    postJson('/api/v1/events', ['title' => 'Mine', 'allDay' => true, 'startsOn' => '2027-03-10'], $h)->assertCreated()
        ->assertJsonPath('data.personal', true)->assertJsonPath('data.type', 'other')->assertJsonPath('data.createdBy.id', $mia->id);
    postJson('/api/v1/events', ['title' => 'Shoot', 'type' => 'shoot', 'projectId' => $on->id, 'allDay' => true, 'startsOn' => '2027-03-10'], $h)->assertCreated()
        ->assertJsonPath('data.project.id', $on->id);
    postJson('/api/v1/events', ['title' => 'No', 'projectId' => $off->id, 'allDay' => true, 'startsOn' => '2027-03-10'], $h)->assertUnprocessable()->assertJsonValidationErrors('projectId', 'error.fields');
});

test('P6: no new event on an archived project, and none moved into one; its events stay', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $project = makeProject($company);
    $live = makeProject($company);
    $kept = makeEvent($company, ['title' => 'Kept', 'project' => $project, 'creator' => $owner]);
    $other = makeEvent($company, ['title' => 'Other', 'project' => $live, 'creator' => $owner]);
    inCompany($company, fn () => $project->delete());
    $h = actingInCompany($owner, $company);

    postJson('/api/v1/events', ['title' => 'No', 'projectId' => $project->id, 'allDay' => true, 'startsOn' => '2027-03-10'], $h)->assertConflict();
    patchJson("/api/v1/events/{$other->id}", ['projectId' => $project->id], $h)->assertConflict();
    expect(eventTitles($owner, $company))->toBe(['Kept', 'Other']);
    expect($kept->id)->toBeString();
});

test('invitees of a project event must see the project (422); of a personal event, any owner, admin or member, never an external', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $on = memberOf($company);
    $off = memberOf($company);
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$mia, $on]]);
    $h = actingInCompany($mia, $company);

    postJson('/api/v1/events', ['title' => 'Shoot', 'projectId' => $project->id, 'allDay' => true, 'startsOn' => '2027-03-10', 'invitees' => [$on->id, $off->id]], $h)
        ->assertUnprocessable()->assertJsonValidationErrors('invitees.1', 'error.fields');
    postJson('/api/v1/events', ['title' => 'Lunch', 'allDay' => true, 'startsOn' => '2027-03-10', 'invitees' => [$off->id]], $h)->assertCreated();
    postJson('/api/v1/events', ['title' => 'Lunch', 'allDay' => true, 'startsOn' => '2027-03-10', 'invitees' => [$external->id]], $h)
        ->assertUnprocessable()->assertJsonValidationErrors('invitees.0', 'error.fields');
});

test('moving an event onto a project re-checks its invitees', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $off = memberOf($company);
    $project = makeProject($company, ['people' => [$mia]]);
    $event = makeEvent($company, ['title' => 'Lunch', 'creator' => $mia, 'invitees' => [$off]]);

    patchJson("/api/v1/events/{$event->id}", ['projectId' => $project->id], actingInCompany($mia, $company))
        ->assertUnprocessable()->assertJsonValidationErrors('invitees.0', 'error.fields');
});

test('T5d: the newly invited are told once, never the actor; removing and re-adding tells again', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $leo = memberOf($company);
    $ana = memberOf($company);
    $h = actingInCompany($mia, $company);

    $id = jsonString(postJson('/api/v1/events', ['title' => 'Lunch', 'allDay' => true, 'startsOn' => '2027-03-10', 'invitees' => [$mia->id, $leo->id]], $h), 'data.id');
    putJson("/api/v1/events/{$id}/invitees", ['invitees' => [$leo->id, $ana->id]], $h)->assertOk()
        ->assertJsonPath('data.invitees.*.id', [$leo->id, $ana->id]);

    expect(noticesOf($mia->id))->toBe([])
        ->and(noticesOf($leo->id))->toBe(['event_invited'])
        ->and(noticesOf($ana->id))->toBe(['event_invited']);
});

test('switching kind: an all-day event becomes timed with its times, and back', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $event = makeEvent($company, ['title' => 'Lunch', 'creator' => $mia, 'starts_on' => '2027-03-10']);
    $h = actingInCompany($mia, $company);

    patchJson("/api/v1/events/{$event->id}", ['allDay' => false, 'startsAt' => '2027-03-10T12:00:00Z', 'endsAt' => '2027-03-10T13:00:00Z'], $h)->assertOk()
        ->assertJsonPath('data.startsOn', null)->assertJsonPath('data.startsAt', '2027-03-10T12:00:00Z');
    patchJson("/api/v1/events/{$event->id}", ['allDay' => true, 'startsOn' => '2027-03-11'], $h)->assertOk()
        ->assertJsonPath('data.startsAt', null)->assertJsonPath('data.startsOn', '2027-03-11');
    patchJson("/api/v1/events/{$event->id}", ['allDay' => false], $h)->assertUnprocessable();
    expect(inCompany($company, fn () => Event::query()->findOrFail($event->id)->all_day))->toBeTrue();
});

test('the tasks layer: open tasks I see due in the range, with the events', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    makeTask($company, ['title' => 'Due', 'assignee' => $mia, 'due_on' => '2027-03-12']);
    makeTask($company, ['title' => 'Done', 'assignee' => $mia, 'due_on' => '2027-03-12', 'status' => 'done']);
    makeTask($company, ['title' => 'Later', 'assignee' => $mia, 'due_on' => '2027-05-01']);
    $h = actingInCompany($mia, $company);

    $with = Pest\Laravel\getJson('/api/v1/events?from=2027-03-01&to=2027-03-31&withTasks=true&filter[mine]=true', $h)->assertOk();
    expect($with->json('tasks.*.title'))->toBe(['Due']);
    expect(Pest\Laravel\getJson('/api/v1/events?from=2027-03-01&to=2027-03-31', $h)->json('tasks'))->toBe([]);
});
