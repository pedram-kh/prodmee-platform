<?php

use App\Domain\Content\Actions\ManageStories;
use App\Domain\Content\Models\Story;
use App\Domain\Platform\Models\AccountActivity;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| P4 run 1 (P3, P4 = A): a writer's stories. Draft, publish (title and logline needed), withdraw,
| publish again. A story is the writer's alone: another writer's story is 404. A story withdrawn by
| Prodmee is locked for the writer.
*/

test('a writer creates a draft, edits it, publishes it, withdraws it and publishes it again; each step logged', function () {
    $writer = makeWriter();
    $h = writerHeaders($writer);

    $id = jsonString(postJson('/api/v1/me/stories', ['title' => ' La Frontera ', 'format' => 'series', 'language' => 'es', 'genre' => 'drama'], $h)->assertCreated()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.productionStage', 'concept')->assertJsonPath('data.stagePercent', 12)
        ->assertJsonPath('data.title', 'La Frontera'), 'data.id');

    // No logline yet: not publishable.
    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$id}/publish", [], $h)->assertStatus(422)->assertJsonPath('error.code', 'story_not_publishable');

    app('auth')->forgetGuards();
    patchJson("/api/v1/me/stories/{$id}", ['logline' => 'Two smugglers.', 'productionStage' => 'script', 'whyNow' => 'Because.'], $h)->assertOk()
        ->assertJsonPath('data.whyNow', 'Because.');

    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$id}/publish", [], $h)->assertOk()->assertJsonPath('data.status', 'available');
    expect(Story::query()->findOrFail($id)->published_at)->not->toBeNull();

    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$id}/withdraw", [], $h)->assertOk()->assertJsonPath('data.status', 'withdrawn')
        ->assertJsonPath('data.withdrawnByProdmee', false)->assertJsonPath('data.editable', true);
    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$id}/withdraw", [], $h)->assertStatus(409);
    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$id}/publish", [], $h)->assertOk()->assertJsonPath('data.status', 'available');

    $events = AccountActivity::query()->where('user_id', $writer->user_id)->orderBy('created_at')->orderBy('id')->pluck('event')->all();
    expect($events)->toContain('story.created', 'story.updated', 'story.published', 'story.withdrawn');
    $updated = AccountActivity::query()->where('user_id', $writer->user_id)->where('event', 'story.updated')->value('properties');
    assert(is_array($updated));
    expect($updated['fields'])->toEqualCanonicalizing(['logline', 'production_stage', 'why_now']);
});

test('a field outside the lists is refused: format, genre, language, stage', function (array $body) {
    $h = writerHeaders(makeWriter());
    postJson('/api/v1/me/stories', ['title' => 'T', 'format' => 'series', 'language' => 'en', ...$body], $h)->assertStatus(422);
})->with([
    'format' => [['format' => 'opera']],
    'genre' => [['genre' => 'telenovela']],
    'language' => [['language' => 'xx']],
    'stage' => [['productionStage' => 'shooting']],
    'long title' => [['title' => str_repeat('a', 201)]],
]);

test('another writer\'s story is 404 on every writer route, and is not in their list', function () {
    $ana = makeWriter('Ana');
    $ben = makeWriter('Ben');
    $story = makeStory($ana);
    $h = writerHeaders($ben);

    $base = "/api/v1/me/stories/{$story->id}";
    $calls = [
        fn () => getJson($base, $h),
        fn () => patchJson($base, ['title' => 'Mine'], $h),
        fn () => postJson("{$base}/publish", [], $h),
        fn () => postJson("{$base}/withdraw", [], $h),
        fn () => getJson("{$base}/documents", $h),
    ];
    foreach ($calls as $call) {
        app('auth')->forgetGuards();
        $call()->assertNotFound();
    }
    app('auth')->forgetGuards();
    expect(getJson('/api/v1/me/stories', $h)->assertOk()->json('data'))->toBe([]);
    expect($story->refresh()->title)->toBe('The Border');
});

test('a story withdrawn by Prodmee is locked for its writer: no edit, no publish; the reason shown', function () {
    [$admin] = enrolledAdmin();
    $writer = makeWriter();
    $story = makeStory($writer, [], 'available');
    $story->forceFill(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by' => $admin->id, 'withdraw_reason' => 'Copyright claim'])->save();
    $h = writerHeaders($writer);

    getJson("/api/v1/me/stories/{$story->id}", $h)->assertOk()
        ->assertJsonPath('data.withdrawnByProdmee', true)->assertJsonPath('data.withdrawReason', 'Copyright claim')->assertJsonPath('data.editable', false);
    app('auth')->forgetGuards();
    patchJson("/api/v1/me/stories/{$story->id}", ['title' => 'New'], $h)->assertStatus(409)->assertJsonPath('error.code', 'story_not_editable');
    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$story->id}/publish", [], $h)->assertStatus(409);
});

test('publishing is limited to 20 a day per writer', function () {
    $writer = makeWriter();
    RateLimiter::clear('story-publish:'.$writer->user_id);
    $h = writerHeaders($writer);
    foreach (range(1, ManageStories::PUBLISH_PER_DAY) as $i) {
        $s = makeStory($writer, ['title' => "S{$i}"]);
        app('auth')->forgetGuards();
        postJson("/api/v1/me/stories/{$s->id}/publish", [], $h)->assertOk();
    }
    $last = makeStory($writer, ['title' => 'One more']);
    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$last->id}/publish", [], $h)->assertStatus(429);
    expect($last->refresh()->status->value)->toBe('draft');
    RateLimiter::clear('story-publish:'.$writer->user_id);
});

test('the list is the writer\'s own stories, newest first, with every status', function () {
    $writer = makeWriter();
    makeStory($writer, ['title' => 'Draft']);
    travel(1)->minutes();
    makeStory($writer, ['title' => 'Live'], 'available');
    makeStory(makeWriter('Other'), ['title' => 'Not mine'], 'available');

    $titles = array_column((array) getJson('/api/v1/me/stories', writerHeaders($writer))->assertOk()->json('data'), 'title');
    expect($titles)->toBe(['Live', 'Draft']);
});
