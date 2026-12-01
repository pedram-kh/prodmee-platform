<?php

use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Models\EventInvitee;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

/*
| CH-010 part B: the database keeps an event, its project and its invitees inside one company; an
| event is exactly one kind (all-day or timed); a person who leaves the company leaves its
| invitations.
*/

test('an event cannot point at another company\'s project; an invitee of another company is refused', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $theirs = makeProject($beta);
    $sam = memberOf($beta);
    $event = makeEvent($acme);

    expect(fn () => inCompany($acme, fn () => Event::query()->create(['title' => 'X', 'all_day' => true, 'starts_on' => '2027-03-10', 'project_id' => $theirs->id])))->toThrow(QueryException::class)
        ->and(fn () => inCompany($acme, fn () => EventInvitee::query()->create(['event_id' => $event->id, 'user_id' => $sam->id])))->toThrow(QueryException::class);
});

test('an event is all-day or timed, never both nor neither; it ends after it starts', function () {
    $acme = makeCompany();
    $both = ['title' => 'X', 'all_day' => true, 'starts_on' => '2027-03-10', 'starts_at' => Carbon::parse('2027-03-10T10:00:00Z'), 'ends_at' => Carbon::parse('2027-03-10T11:00:00Z')];
    $neither = ['title' => 'X', 'all_day' => false];
    $backwards = ['title' => 'X', 'all_day' => false, 'starts_at' => Carbon::parse('2027-03-10T10:00:00Z'), 'ends_at' => Carbon::parse('2027-03-10T09:00:00Z')];

    foreach ([$both, $neither, $backwards] as $fields) {
        expect(fn () => inCompany($acme, fn () => Event::query()->create($fields)))->toThrow(QueryException::class);
    }
});

test('a person who leaves the company leaves its invitations; the event stays', function () {
    $company = makeCompany();
    $leo = memberOf($company);
    $event = makeEvent($company, ['invitees' => [$leo]]);

    inCompany($company, fn () => Membership::query()->where('user_id', $leo->id)->delete());

    expect(inCompany($company, fn () => EventInvitee::query()->where('event_id', $event->id)->count()))->toBe(0)
        ->and(inCompany($company, fn () => Event::query()->whereKey($event->id)->exists()))->toBeTrue();
});
