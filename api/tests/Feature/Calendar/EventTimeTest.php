<?php

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| CH-010 P3, T5e: a timed event is an instant (stored in UTC, given with any offset); the range is
| the person's own days, in their time zone, across the 2027 DST changes (Miami 14 March, Madrid
| 28 March; Mexico City has none). An all-day event is the same calendar days for everyone.
*/

test('a timed event is stored as the instant given, whatever the offset', function () {
    $company = makeCompany();
    $mia = memberOf($company, 'member', ['time_zone' => 'Europe/Madrid']);

    postJson('/api/v1/events', ['title' => 'Call', 'allDay' => false, 'startsAt' => '2027-03-29T10:00:00+02:00', 'endsAt' => '2027-03-29T11:00:00+02:00'], actingInCompany($mia, $company))
        ->assertCreated()
        ->assertJsonPath('data.startsAt', '2027-03-29T08:00:00Z')
        ->assertJsonPath('data.endsAt', '2027-03-29T09:00:00Z')
        ->assertJsonPath('data.allDay', false)
        ->assertJsonPath('data.startsOn', null);
});

test('the range is the person\'s own days: one instant falls on different days in Madrid and Mexico City', function () {
    $company = makeCompany();
    $madrid = memberOf($company, 'owner', ['time_zone' => 'Europe/Madrid']);
    $mexico = memberOf($company, 'admin', ['time_zone' => 'America/Mexico_City']);
    $project = makeProject($company);
    // 05:30 UTC on the 11th: 06:30 on the 11th in Madrid, 23:30 on the 10th in Mexico City.
    makeEvent($company, ['title' => 'Late call', 'project' => $project, 'starts_at' => '2027-03-11T05:30:00Z', 'ends_at' => '2027-03-11T06:00:00Z']);

    expect(eventTitles($madrid, $company, '2027-03-10', '2027-03-10'))->toBe([])
        ->and(eventTitles($madrid, $company, '2027-03-11', '2027-03-11'))->toBe(['Late call'])
        ->and(eventTitles($mexico, $company, '2027-03-10', '2027-03-10'))->toBe(['Late call'])
        ->and(eventTitles($mexico, $company, '2027-03-11', '2027-03-11'))->toBe([]);
});

test('across DST: Miami\'s short day (14 March) and Madrid\'s (28 March) hold their own events only', function () {
    $company = makeCompany();
    $miami = memberOf($company, 'owner', ['time_zone' => 'America/New_York']);
    $madrid = memberOf($company, 'admin', ['time_zone' => 'Europe/Madrid']);
    $project = makeProject($company);
    // Miami: 14 March runs 05:00Z to 04:00Z the next day (23 hours).
    makeEvent($company, ['title' => 'Miami last hour', 'project' => $project, 'starts_at' => '2027-03-15T03:30:00Z', 'ends_at' => '2027-03-15T03:45:00Z']);
    makeEvent($company, ['title' => 'Miami next day', 'project' => $project, 'starts_at' => '2027-03-15T04:10:00Z', 'ends_at' => '2027-03-15T04:20:00Z']);
    // Madrid: 28 March runs 23:00Z on the 27th to 22:00Z on the 28th (23 hours).
    makeEvent($company, ['title' => 'Madrid first hour', 'project' => $project, 'starts_at' => '2027-03-27T23:10:00Z', 'ends_at' => '2027-03-27T23:20:00Z']);
    makeEvent($company, ['title' => 'Madrid after', 'project' => $project, 'starts_at' => '2027-03-28T22:10:00Z', 'ends_at' => '2027-03-28T22:20:00Z']);

    expect(eventTitles($miami, $company, '2027-03-14', '2027-03-14'))->toBe(['Miami last hour'])
        ->and(eventTitles($madrid, $company, '2027-03-28', '2027-03-28'))->toBe(['Madrid first hour']);
});

test('an all-day event is the same days for everyone; several days show on each', function () {
    $company = makeCompany();
    $madrid = memberOf($company, 'owner', ['time_zone' => 'Europe/Madrid']);
    $mexico = memberOf($company, 'admin', ['time_zone' => 'America/Mexico_City']);
    makeEvent($company, ['title' => 'Festival', 'project' => makeProject($company), 'starts_on' => '2027-03-30', 'ends_on' => '2027-04-02']);

    foreach ([$madrid, $mexico] as $person) {
        expect(eventTitles($person, $company, '2027-04-01', '2027-04-01'))->toBe(['Festival'])
            ->and(eventTitles($person, $company, '2027-03-29', '2027-03-29'))->toBe([])
            ->and(eventTitles($person, $company, '2027-04-03', '2027-04-03'))->toBe([]);
    }
});

test('a broken span or a long range is refused (422)', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $h = actingInCompany($mia, $company);

    postJson('/api/v1/events', ['title' => 'X', 'allDay' => false, 'startsAt' => '2027-03-10T10:00:00Z', 'endsAt' => '2027-03-10T09:00:00Z'], $h)->assertUnprocessable()->assertJsonValidationErrors('endsAt', 'error.fields');
    postJson('/api/v1/events', ['title' => 'X', 'allDay' => true], $h)->assertUnprocessable()->assertJsonValidationErrors('startsOn', 'error.fields');
    postJson('/api/v1/events', ['title' => 'X', 'allDay' => true, 'startsOn' => '2027-03-10', 'endsOn' => '2027-03-09'], $h)->assertUnprocessable()->assertJsonValidationErrors('endsOn', 'error.fields');
    getJson('/api/v1/events?from=2027-01-01&to=2027-04-01', $h)->assertUnprocessable()->assertJsonValidationErrors('to', 'error.fields');
});
