<?php

use App\Domain\Slate\Services\IcsWriter;
use Illuminate\Support\Carbon;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/*
| CH-010 K4, T6g: the .ics file is safe text (RFC 5545): escaped, folded, a stable UID per item;
| nothing but titles and project names; timed events in UTC and all-day dates with an exclusive end,
| right in Madrid, Mexico City and Miami across their 2027 DST changes.
*/

test('K4: a hostile title is escaped and cannot add a line, a property or an event', function () {
    $ics = IcsWriter::calendar('Acme, Inc; "the" \\ team', [[
        'uid' => 'e1@events.prodmee', 'stamp' => Carbon::parse('2027-03-01T00:00:00Z'),
        'summary' => "Shoot, day; 1\r\nEND:VEVENT\r\nBEGIN:VEVENT\nSUMMARY:pwned\\x\x07",
        'allDay' => true, 'startsOn' => '2027-03-10', 'endsOn' => null,
    ]]);

    expect($ics)->toContain('X-WR-CALNAME:Acme\\, Inc\; "the" \\\\ team')
        ->toContain('SUMMARY:Shoot\\, day\; 1\\nEND:VEVENT\\nBEGIN:VEVENT\\nSUMMARY:pwned\\\\x')
        ->and(substr_count($ics, "BEGIN:VEVENT\r\n"))->toBe(1)
        ->and(substr_count($ics, "\r\nEND:VEVENT\r\n"))->toBe(1)
        ->and($ics)->not->toContain("\x07");
    foreach (explode("\r\n", rtrim($ics, "\r\n")) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
    }
});

test('K4: long lines fold at 75 octets without splitting a character; unfolding gives the text back', function () {
    $title = str_repeat('Rodaje en Cádiz · ñandú ', 8);
    $ics = IcsWriter::calendar('Acme', [[
        'uid' => 'e1@events.prodmee', 'stamp' => Carbon::parse('2027-03-01T00:00:00Z'),
        'summary' => $title, 'allDay' => true, 'startsOn' => '2027-03-10', 'endsOn' => '2027-03-12',
    ]]);
    foreach (explode("\r\n", $ics) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75)->and(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }
    expect(str_replace("\r\n ", '', $ics))->toContain('SUMMARY:'.$title)
        ->toContain('DTSTART;VALUE=DATE:20270310')->toContain('DTEND;VALUE=DATE:20270313');
});

test('K4: the feed has a stable UID per item and no description, attendee, organizer or email', function () {
    Carbon::setTestNow('2027-03-01 12:00:00');
    $company = makeCompany();
    $mia = memberOf($company);
    $leo = memberOf($company);
    $event = makeEvent($company, ['title' => 'Lunch', 'creator' => $mia, 'invitees' => [$leo], 'starts_on' => '2027-03-10']);
    $token = feedFor($mia, $company);
    $one = feedText($token);
    $two = feedText($token);

    expect($one)->toContain("UID:{$event->id}@events.prodmee")
        ->and(substr_count($two, "UID:{$event->id}@events.prodmee"))->toBe(1);
    foreach (['DESCRIPTION', 'ATTENDEE', 'ORGANIZER', 'COMMENT', 'mailto:', '@example.test', $leo->name, $mia->email] as $absent) {
        expect($one)->not->toContain($absent);
    }
    Carbon::setTestNow();
});

test('T6g: one meeting made at 10:00 in Madrid, Mexico City and Miami, each the day after its DST change, is the right UTC instant', function () {
    Carbon::setTestNow('2027-03-01 12:00:00');
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $h = actingInCompany($owner, $company);
    $project = makeProject($company);
    foreach ([
        ['Madrid', '2027-03-29T10:00:00+02:00', '20270329T080000Z'],
        ['Madrid before', '2027-03-27T10:00:00+01:00', '20270327T090000Z'],
        ['Mexico', '2027-03-29T10:00:00-06:00', '20270329T160000Z'],
        ['Miami', '2027-03-15T10:00:00-04:00', '20270315T140000Z'],
        ['Miami before', '2027-03-13T10:00:00-05:00', '20270313T150000Z'],
    ] as [$title, $at, $_]) {
        postJson('/api/v1/events', ['title' => $title, 'projectId' => $project->id, 'allDay' => false, 'startsAt' => $at, 'endsAt' => Carbon::parse($at)->addHour()->toIso8601String()], $h)->assertCreated();
    }
    postJson('/api/v1/events', ['title' => 'Festival', 'projectId' => $project->id, 'allDay' => true, 'startsOn' => '2027-03-27', 'endsOn' => '2027-03-28'], $h)->assertCreated();
    $ics = str_replace("\r\n ", '', feedText(feedFor($owner, $company)));

    expect($ics)->toContain("DTSTART:20270329T080000Z\r\nDTEND:20270329T090000Z\r\nSUMMARY:Madrid")
        ->toContain("DTSTART:20270327T090000Z\r\nDTEND:20270327T100000Z\r\nSUMMARY:Madrid before")
        ->toContain("DTSTART:20270329T160000Z\r\nDTEND:20270329T170000Z\r\nSUMMARY:Mexico")
        ->toContain("DTSTART:20270315T140000Z\r\nDTEND:20270315T150000Z\r\nSUMMARY:Miami")
        ->toContain("DTSTART:20270313T150000Z\r\nDTEND:20270313T160000Z\r\nSUMMARY:Miami before")
        ->toContain("DTSTART;VALUE=DATE:20270327\r\nDTEND;VALUE=DATE:20270329\r\nTRANSP:TRANSPARENT\r\nSUMMARY:Festival");
    Carbon::setTestNow();
});

test('every answer is no-store and noindex', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $ok = fetchFeed(feedFor($mia, $company));
    $miss = get('/api/v1/public/calendar/cal_'.str_repeat('Z', 43).'.ics');
    foreach ([$ok, $miss] as $r) {
        expect((string) $r->headers->get('cache-control'))->toContain('no-store')
            ->and((string) $r->headers->get('x-robots-tag'))->toContain('noindex');
    }
});
