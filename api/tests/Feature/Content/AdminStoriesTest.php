<?php

use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\PlatformActivity;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P4 run 1 (P10 = A, Clearance Q2): the console's Stories. A platform admin lists published and
| withdrawn stories (never drafts), unpublishes one with a reason (the writer is told and sees the
| reason; Discover drops it) and republishes one Prodmee withdrew (never one the writer withdrew).
| Access (admin only, a fresh second factor for the two writes) is covered for every console route
| by AdminAccessTest.
*/

test('the list shows published and withdrawn stories, never drafts; searches title and pen name; filters status', function () {
    [$admin] = enrolledAdmin();
    [$h] = adminHeaders($admin);
    $w = makeWriter('La Pluma');
    makeStory($w, ['title' => 'Draft']);
    makeStory($w, ['title' => 'Live'], 'available');
    makeStory(makeWriter('Otro'), ['title' => 'Gone'], 'withdrawn');

    $titles = fn (string $q = '') => array_column((array) getJson('/api/v1/admin/stories'.($q === '' ? '' : '?'.$q), $h)->assertOk()->json('data'), 'title');
    expect($titles())->toEqualCanonicalizing(['Live', 'Gone'])
        ->and($titles('q=pluma'))->toBe(['Live'])
        ->and($titles('q=gon'))->toBe(['Gone'])
        ->and($titles('status=withdrawn'))->toBe(['Gone']);
});

test('unpublish: needs a reason; withdraws the story, tells the writer, logs on both sides; Discover drops it', function () {
    [$admin] = enrolledAdmin();
    [$h] = adminHeaders($admin);
    $writer = makeWriter();
    $story = makeStory($writer, ['title' => 'Live'], 'available');
    $acme = makeCompany(['name' => 'Acme']);
    $producer = actingInCompany(memberOf($acme), $acme);

    app('auth')->forgetGuards();
    postJson("/api/v1/admin/stories/{$story->id}/unpublish", ['reason' => ''], $h)->assertStatus(422);
    app('auth')->forgetGuards();
    postJson("/api/v1/admin/stories/{$story->id}/unpublish", ['reason' => 'A rights claim'], $h)->assertOk()
        ->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.withdrawnByProdmee', true)->assertJsonPath('data.withdrawReason', 'A rights claim');

    expect(noticesOf($writer->user_id))->toBe(['content_story_unpublished'])
        ->and(AccountActivity::query()->where('user_id', $writer->user_id)->where('event', 'story.unpublished')->value('actor_id'))->toBe($admin->id)
        ->and(PlatformActivity::query()->where('event', 'story.unpublished')->count())->toBe(1)
        ->and(discoverTitles($producer))->toBe([]);

    // The writer sees the reason.
    app('auth')->forgetGuards();
    getJson("/api/v1/me/stories/{$story->id}", writerHeaders($writer))->assertJsonPath('data.withdrawReason', 'A rights claim');

    // Not twice.
    app('auth')->forgetGuards();
    postJson("/api/v1/admin/stories/{$story->id}/unpublish", ['reason' => 'Again'], $h)->assertStatus(409);
});

test('republish: a story Prodmee withdrew returns to Discover; one the writer withdrew is refused', function () {
    [$admin] = enrolledAdmin();
    [$h] = adminHeaders($admin);
    $writer = makeWriter();
    $story = makeStory($writer, ['title' => 'Live'], 'available');
    $own = makeStory($writer, ['title' => 'Mine'], 'withdrawn');
    $acme = makeCompany(['name' => 'Acme']);
    $producer = actingInCompany(memberOf($acme), $acme);

    postJson("/api/v1/admin/stories/{$story->id}/unpublish", ['reason' => 'Checking'], $h)->assertOk();
    app('auth')->forgetGuards();
    postJson("/api/v1/admin/stories/{$story->id}/republish", [], $h)->assertOk()->assertJsonPath('data.status', 'available')->assertJsonPath('data.withdrawReason', null);
    app('auth')->forgetGuards();
    postJson("/api/v1/admin/stories/{$own->id}/republish", [], $h)->assertStatus(409)->assertJsonPath('error.code', 'story_not_withdrawn');

    expect(discoverTitles($producer))->toBe(['Live'])
        ->and(PlatformActivity::query()->where('event', 'story.republished')->count())->toBe(1);
});

test('a draft is not reachable from the console', function () {
    [$admin] = enrolledAdmin();
    [$h] = adminHeaders($admin);
    $draft = makeStory(makeWriter());

    postJson("/api/v1/admin/stories/{$draft->id}/unpublish", ['reason' => 'Nope'], $h)->assertNotFound();
});
