<?php

use App\Domain\Platform\Models\CompanyActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| The distribution list and notify (P2-05 B-S7; DB-5, DB-7 = A, DB-8 = A, D-B4): the owner company's
| internal people on the project only; emails optional and unique per project ignoring case; a mail
| draft's addresses capped at 100 and returned only to them; nothing ever sent.
*/

function distributionUrl(string $projectId, string $rest = ''): string
{
    return "/api/v1/projects/{$projectId}/distribution{$rest}";
}

test('DB-7 = A: the owner company\'s people on the project read and write; partners, externals and a member off it get 404', function () {
    $w = depthWorld();
    postJson(distributionUrl($w['project']->id), ['name' => 'Ana Torres', 'email' => 'ana@example.com', 'group' => 'cast'], ($w['as'])('member'))->assertCreated();

    expect(getJson(distributionUrl($w['project']->id), ($w['as'])('owner'))->assertOk()->json('data'))->toBe([
        ['id' => DB::table('distribution_contacts')->value('id'), 'name' => 'Ana Torres', 'email' => 'ana@example.com', 'group' => 'cast'],
    ]);
    foreach (['reader', 'editor', 'external', 'outsider'] as $who) {
        getJson(distributionUrl($w['project']->id), ($w['as'])($who))->assertNotFound();
        getJson(distributionUrl($w['project']->id, '/addresses?group=all'), ($w['as'])($who))->assertNotFound();
        postJson(distributionUrl($w['project']->id), ['name' => 'X', 'group' => 'crew'], ($w['as'])($who))->assertNotFound();
    }
    expect(DB::table('distribution_contacts')->count())->toBe(1);
});

test('DB-8 = A: an email is optional, valid, unique per project ignoring case; another project may repeat it', function () {
    $w = depthWorld();
    $url = distributionUrl($w['project']->id);
    postJson($url, ['name' => 'No email', 'group' => 'crew'], ($w['as'])('owner'))->assertCreated();
    postJson($url, ['name' => 'Ana', 'email' => 'ana@example.com', 'group' => 'cast'], ($w['as'])('owner'))->assertCreated();
    postJson($url, ['name' => 'Ana again', 'email' => 'ANA@example.com', 'group' => 'other'], ($w['as'])('owner'))->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['email']]]);
    postJson($url, ['name' => 'Bad', 'email' => 'not an email', 'group' => 'cast'], ($w['as'])('owner'))->assertStatus(422);
    postJson($url, ['name' => 'Bad', 'group' => 'extras'], ($w['as'])('owner'))->assertStatus(422);
    $other = makeProject($w['acme'], ['people' => [$w['member']]]);
    postJson(distributionUrl($other->id), ['name' => 'Ana', 'email' => 'ana@example.com', 'group' => 'cast'], ($w['as'])('member'))->assertCreated();

    $id = jsonString(getJson($url, ($w['as'])('owner')), 'data.1.id');
    patchJson($url."/{$id}", ['group' => 'crew', 'email' => null], ($w['as'])('owner'))->assertOk()->assertJsonPath('data.email', null);
    deleteJson($url."/{$id}", [], ($w['as'])('owner'))->assertNoContent();
    expect(DB::table('distribution_contacts')->whereNotNull('deleted_at')->count())->toBe(1);
});

test('D-B4, DB-5: notify returns a group\'s addresses only, capped, records the group and count, and sends nothing', function () {
    Mail::fake();
    config(['prodmee.slate.notify_max_addresses' => 2]);
    $w = depthWorld();
    $url = distributionUrl($w['project']->id);
    foreach ([['Zoe', 'zoe@x.test', 'cast'], ['Ana', 'ana@x.test', 'cast'], ['Bea', 'bea@x.test', 'cast'], ['Carl', 'carl@x.test', 'crew'], ['No mail', null, 'cast']] as [$name, $email, $group]) {
        postJson($url, ['name' => $name, 'email' => $email, 'group' => $group], ($w['as'])('owner'))->assertCreated();
    }

    $crew = getJson($url.'/addresses?group=crew', ($w['as'])('member'))->assertOk();
    expect($crew->json('data'))->toBe(['addresses' => ['carl@x.test'], 'total' => 1, 'capped' => false]);
    $cast = getJson($url.'/addresses?group=cast', ($w['as'])('member'))->assertOk();
    expect($cast->json('data'))->toBe(['addresses' => ['ana@x.test', 'bea@x.test'], 'total' => 3, 'capped' => true]);
    getJson($url.'/addresses?group=extras', ($w['as'])('member'))->assertStatus(422);

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    $rows = inCompany($w['acme'], fn () => CompanyActivity::query()->where('event', 'project.notify_opened')->orderBy('created_at')->orderBy('id')->get());
    expect($rows->pluck('properties')->all())->toEqual([['group' => 'crew', 'count' => 1], ['group' => 'cast', 'count' => 2]])
        ->and(json_encode($rows->all()))->not->toContain('@x.test');
    $changes = inCompany($w['acme'], fn () => CompanyActivity::query()->where('event', 'project.distribution_changed')->get());
    expect($changes)->toHaveCount(5)
        ->and(json_encode($changes->all()))->not->toContain('@x.test')
        ->and(json_encode($changes->all()))->not->toContain('Zoe');
});

test('DB-13: list writes on an archived project are 409', function () {
    $w = depthWorld();
    $url = distributionUrl($w['project']->id);
    $id = jsonString(postJson($url, ['name' => 'Ana', 'group' => 'cast'], ($w['as'])('owner')), 'data.id');
    inCompany($w['acme'], fn () => $w['project']->delete());

    postJson($url, ['name' => 'Bea', 'group' => 'cast'], ($w['as'])('owner'))->assertStatus(409);
    patchJson($url."/{$id}", ['name' => 'B'], ($w['as'])('owner'))->assertStatus(409);
    deleteJson($url."/{$id}", [], ($w['as'])('owner'))->assertStatus(409);
    getJson($url, ($w['as'])('owner'))->assertOk();
});
