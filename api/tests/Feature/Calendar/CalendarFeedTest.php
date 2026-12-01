<?php

use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\CalendarFeed;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| CH-010 T6 (a–i), K3, K4, P8, P13, P14; tenancy.md X12 and S9. The subscribe link carries what its
| person may see at each fetch; every unavailable case is the same answer; the token is never stored
| plain, logged or in activity; the file is safe text.
*/

beforeEach(fn () => RateLimiter::clear('public-share-miss:127.0.0.1'));

test('T6a: the feed holds what the person sees now: their events, a project they are on, invitations; never another person\'s private event (K1)', function () {
    Carbon::setTestNow('2027-03-01 12:00:00');
    $company = makeCompany();
    $mia = memberOf($company);
    $leo = memberOf($company);
    $on = makeProject($company, ['title' => 'Ferry', 'people' => [$mia]]);
    $off = makeProject($company, ['title' => 'Secret']);
    makeEvent($company, ['title' => 'Mine', 'creator' => $mia, 'starts_on' => '2027-03-10']);
    makeEvent($company, ['title' => 'Shoot', 'project' => $on, 'starts_on' => '2027-03-11']);
    makeEvent($company, ['title' => 'Hidden', 'project' => $off, 'starts_on' => '2027-03-12']);
    makeEvent($company, ['title' => 'Leo private', 'creator' => $leo, 'starts_on' => '2027-03-13']);
    makeEvent($company, ['title' => 'Lunch', 'creator' => $leo, 'invitees' => [$mia], 'starts_on' => '2027-03-14']);
    $token = feedFor($mia, $company);

    fetchFeed($token)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    $ics = feedText($token);
    expect($ics)->toContain('SUMMARY:Mine')->toContain('SUMMARY:Shoot · Ferry')->toContain('SUMMARY:Lunch');
    foreach (['Hidden', 'Secret', 'Leo private'] as $absent) {
        expect($ics)->not->toContain($absent);
    }

    // Taken off the project between two fetches: its events leave at the next one.
    inCompany($company, fn () => ProjectMember::query()->where('user_id', $mia->id)->delete());
    expect(feedText($token))->not->toContain('Shoot');
    Carbon::setTestNow();
});

test('T6c: unknown, malformed, replaced, turned off, a disabled account, a left company, an external, a suspended company, links off: one identical answer', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    makeEvent($company, ['title' => 'Mine', 'creator' => $mia]);
    $reference = answerOf(fetchFeed('cal_'.str_repeat('A', 43)));
    expect($reference)->toStartWith('404|');
    $same = fn (string $token) => expect(answerOf(fetchFeed($token)))->toBe($reference);

    $same('nonsense');
    $same('shr_'.str_repeat('A', 43));
    $old = feedFor($mia, $company);
    $new = feedFor($mia, $company);
    $same($old);
    fetchFeed($new)->assertOk();

    // Links off (P8): every link not available; on again, it works again.
    inCompany($company, fn () => CompanySettings::query()->firstOrFail()->forceFill(['calendar_feeds_allowed' => false])->save());
    $same($new);
    app('auth')->forgetGuards();
    postJson('/api/v1/me/calendar-feed', [], actingInCompany($mia, $company))->assertStatus(409)->assertJsonPath('error.code', 'calendar_feeds_off');
    inCompany($company, fn () => CompanySettings::query()->firstOrFail()->forceFill(['calendar_feeds_allowed' => true])->save());
    fetchFeed($new)->assertOk();

    // The person made external, then disabled; the company suspended.
    inCompany($company, fn () => Membership::query()->where('user_id', $mia->id)->update(['role' => 'external']));
    $same($new);
    inCompany($company, fn () => Membership::query()->where('user_id', $mia->id)->update(['role' => 'member', 'status' => 'disabled']));
    $same($new);
    inCompany($company, fn () => Membership::query()->where('user_id', $mia->id)->update(['status' => 'active']));
    fetchFeed($new)->assertOk();
    $mia->forceFill(['status' => 'disabled'])->save();
    $same($new);
    $mia->forceFill(['status' => 'active'])->save();
    $company->forceFill(['status' => 'suspended'])->save();
    $same($new);
    $company->forceFill(['status' => 'active'])->save();

    // Turned off by the person.
    app('auth')->forgetGuards();
    deleteJson('/api/v1/me/calendar-feed', [], actingInCompany($mia, $company))->assertNoContent();
    $same($new);
    expect($owner->id)->toBeString();
});

test('T6b, K3: the token is never stored plain, never in activity; last_used_at only (no address or agent), written after S9', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $token = feedFor($mia, $company);
    $row = inCompany($company, fn () => CalendarFeed::query()->sole());

    expect($row->token_hash)->toBe(hash('sha256', $token))
        ->and($row->token_encrypted)->not->toContain($token)
        ->and($row->last_used_at)->toBeNull()
        ->and((string) json_encode($row->toArray()))->not->toContain($token)
        ->and((string) json_encode($row->toArray()))->not->toContain($row->token_hash);
    // A fetch that answers "not available" (links off) records nothing.
    inCompany($company, fn () => CompanySettings::query()->firstOrFail()->forceFill(['calendar_feeds_allowed' => false])->save());
    fetchFeed($token)->assertNotFound();
    expect($row->refresh()->last_used_at)->toBeNull();
    inCompany($company, fn () => CompanySettings::query()->firstOrFail()->forceFill(['calendar_feeds_allowed' => true])->save());
    fetchFeed($token)->assertOk();
    $row->refresh();
    expect($row->last_used_at)->not->toBeNull()
        ->and(array_keys($row->getAttributes()))->toBe(['id', 'company_id', 'user_id', 'token_hash', 'token_encrypted', 'include_tasks', 'last_used_at', 'created_at', 'updated_at'])
        ->and(inCompany($company, fn () => CompanyActivity::query()->get()->toJson()))->not->toContain($token)
        ->and(AccountActivity::query()->get()->toJson())->not->toContain($token);
});

test('T6d: off until made; events only, or with my own open task due dates; the address is shown to me again', function () {
    Carbon::setTestNow('2027-03-01 12:00:00');
    $company = makeCompany();
    $mia = memberOf($company);
    $h = actingInCompany($mia, $company);
    getJson('/api/v1/me/calendar-feed', $h)->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.url', null)->assertJsonPath('data.allowed', true);
    makeTask($company, ['title' => 'Call the lab', 'assignee' => $mia, 'due_on' => '2027-03-05']);
    makeTask($company, ['title' => 'Not mine', 'assignee' => memberOf($company), 'due_on' => '2027-03-05']);
    $token = feedFor($mia, $company);

    expect(feedText($token))->not->toContain('Call the lab');
    app('auth')->forgetGuards();
    patchJson('/api/v1/me/calendar-feed', ['includeTasks' => true], actingInCompany($mia, $company))->assertOk()->assertJsonPath('data.includeTasks', true);
    expect(feedText($token))->toContain('SUMMARY:Task due: Call the lab')
        ->and(feedText($token))->not->toContain('Not mine');
    app('auth')->forgetGuards();
    expect(getJson('/api/v1/me/calendar-feed', actingInCompany($mia, $company))->json('data.url'))->toEndWith($token.'.ics');
    Carbon::setTestNow();
});

test('T7: an external or a partner cannot make a link (403)', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');

    postJson('/api/v1/me/calendar-feed', [], actingInCompany($external, $company))->assertForbidden();
});

test('P14: 30 days back to 365 ahead', function () {
    Carbon::setTestNow('2027-03-01 12:00:00');
    $company = makeCompany();
    $mia = memberOf($company);
    foreach (['2027-01-29' => 'Too old', '2027-01-31' => 'Old enough', '2028-02-29' => 'Far enough', '2028-03-02' => 'Too far'] as $day => $title) {
        makeEvent($company, ['title' => $title, 'creator' => $mia, 'starts_on' => $day]);
    }
    $ics = feedText(feedFor($mia, $company));
    expect($ics)->toContain('Old enough')->toContain('Far enough')
        ->and($ics)->not->toContain('Too old')
        ->and($ics)->not->toContain('Too far');
    Carbon::setTestNow();
});

test('P13: a known link answers 60 times an hour, then 429; misses are counted per address', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $token = feedFor($mia, $company);
    // Thirty a minute for two minutes: under the address limit (60 a minute), at the link's 60 an hour.
    foreach ([0, 1] as $minute) {
        foreach (range(1, 30) as $i) {
            fetchFeed($token)->assertOk();
        }
        Carbon::setTestNow(now()->addMinutes(2));
    }
    fetchFeed($token)->assertStatus(429);

    Carbon::setTestNow(now()->addMinutes(2));
    foreach (range(1, 20) as $i) {
        fetchFeed('cal_'.str_repeat('B', 43))->assertNotFound();
    }
    fetchFeed('cal_'.str_repeat('C', 43))->assertStatus(429);
});

test('P8: owners and admins turn links off and on (logged as a settings change); a member cannot', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);

    patchJson('/api/v1/company', ['calendarFeedsAllowed' => false], actingInCompany($mia, $company))->assertForbidden();
    app('auth')->forgetGuards();
    patchJson('/api/v1/company', ['calendarFeedsAllowed' => false], actingInCompany($owner, $company))->assertOk()
        ->assertJsonPath('data.calendarFeedsAllowed', false);
    app('auth')->forgetGuards();
    $row = getJson('/api/v1/company/activity', actingInCompany($owner, $company))->collect('data')->first();
    expect(data_get($row, 'event'))->toBe('company.settings_changed')
        ->and(data_get($row, 'properties.fields'))->toBe(['calendar_feeds_allowed']);
    app('auth')->forgetGuards();
    getJson('/api/v1/me/calendar-feed', actingInCompany($mia, $company))->assertJsonPath('data.allowed', false);
});
