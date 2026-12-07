<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| The checklist, internal comments and links (P2-01, D7; P8 = A, P9 = A).
*/

test('ticking records who and when; unticking clears them; activity says which item and the value', function () {
    $company = makeCompany();
    $member = memberOf($company, 'member', ['name' => 'Ana']);
    $project = makeProject($company, ['people' => [$member]]);
    $headers = actingInCompany($member, $company);

    putJson("/api/v1/projects/{$project->id}/checklist/dev_deck", ['done' => true], $headers)->assertOk()
        ->assertJsonPath('data.checklist.done', 1)
        ->assertJsonPath('data.checklist.items.0.key', 'dev_deck')
        ->assertJsonPath('data.checklist.items.0.doneBy', ['id' => $member->id, 'name' => 'Ana']);
    putJson("/api/v1/projects/{$project->id}/checklist/dev_deck", ['done' => false], $headers)->assertOk()
        ->assertJsonPath('data.checklist', ['done' => 0, 'total' => 27, 'items' => []]);

    $row = DB::table('project_checklist_items')->first();
    $events = inCompany($company, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->get());
    expect($row?->done_by)->toBeNull()->and($row?->done_at)->toBeNull()
        ->and($events->pluck('properties')->all())->toEqual([['item' => 'dev_deck', 'done' => true], ['item' => 'dev_deck', 'done' => false]]);
});

test('setting the same value twice changes nothing and records nothing; unticking an untouched item writes no row', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    $headers = actingInCompany($member, $company);

    putJson("/api/v1/projects/{$project->id}/checklist/fin_plan", ['done' => true], $headers)->assertOk();
    putJson("/api/v1/projects/{$project->id}/checklist/fin_plan", ['done' => true], $headers)->assertOk();
    putJson("/api/v1/projects/{$project->id}/checklist/post_vfx", ['done' => false], $headers)->assertOk();

    expect(inCompany($company, fn () => CompanyActivity::query()->count()))->toBe(1)
        ->and(DB::table('project_checklist_items')->count())->toBe(1);
});

test('an unknown item key or a missing value is 422', function (string $key, array $body) {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);

    putJson("/api/v1/projects/{$project->id}/checklist/$key", $body, actingInCompany($member, $company))->assertStatus(422);
})->with([['not_an_item', ['done' => true]], ['dev_deck', []], ['dev_deck', ['done' => 'flip']]]);

test('the list counts ticked items for the card', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    $headers = actingInCompany($member, $company);
    foreach (['dev_deck', 'dev_bible', 'del_dist'] as $key) {
        putJson("/api/v1/projects/{$project->id}/checklist/$key", ['done' => true], $headers)->assertOk();
    }
    putJson("/api/v1/projects/{$project->id}/checklist/dev_bible", ['done' => false], $headers)->assertOk();

    getJson('/api/v1/projects', $headers)->assertJsonPath('data.0.checklist', ['done' => 2, 'total' => 27]);
});

test('comments are newest first, paged, with the author read from the account', function () {
    $company = makeCompany();
    $member = memberOf($company, 'member', ['name' => 'Ana']);
    $project = makeProject($company, ['people' => [$member]]);
    $headers = actingInCompany($member, $company);
    foreach (['first', 'second', 'third'] as $i => $body) {
        postJson("/api/v1/projects/{$project->id}/comments", ['body' => "  $body  "], $headers)->assertCreated();
        DB::table('project_comments')->where('body', $body)->update(['created_at' => now()->addMinutes($i)]);
    }

    $page = getJson("/api/v1/projects/{$project->id}/comments?limit=2", $headers)->assertOk();
    $rest = getJson("/api/v1/projects/{$project->id}/comments?limit=2&cursor=".jsonString($page, 'meta.nextCursor'), $headers)->assertOk();

    expect($page->collect('data')->pluck('body')->all())->toBe(['third', 'second'])
        ->and($rest->collect('data')->pluck('body')->all())->toBe(['first'])
        ->and($page->json('data.0.author.name'))->toBe('Ana')
        ->and($page->json('data.0.canDelete'))->toBeTrue()
        ->and(getJson("/api/v1/projects/{$project->id}", $headers)->json('data.commentCount'))->toBe(3);
});

test('a comment whose author is gone has no author; an imported one keeps its name', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    inCompany($company, function () use ($project) {
        ProjectComment::query()->create(['project_id' => $project->id, 'author_id' => null, 'body' => 'orphan']);
    });
    DB::table('project_comments')->insert(['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'project_id' => $project->id, 'author_name' => 'Old Writer', 'body' => 'imported', 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);

    /** @var array<string, array{author: mixed, authorName: mixed}> $data */
    $data = getJson("/api/v1/projects/{$project->id}/comments", actingInCompany($member, $company))->assertOk()->collect('data')->keyBy('body')->all();

    expect($data['orphan']['author'])->toBeNull()->and($data['orphan']['authorName'])->toBeNull()
        ->and($data['imported']['author'])->toBeNull()->and($data['imported']['authorName'])->toBe('Old Writer');
});

test('only the author, an owner or an admin can delete a comment; it is kept, hidden', function () {
    $company = makeCompany();
    $author = memberOf($company);
    $other = memberOf($company);
    $project = makeProject($company, ['people' => [$author, $other]]);
    $id = jsonString(postJson("/api/v1/projects/{$project->id}/comments", ['body' => 'mine'], actingInCompany($author, $company))->assertCreated(), 'data.id');

    // Another member on the project: eligible in every way but authorship.
    deleteJson("/api/v1/projects/{$project->id}/comments/$id", [], actingInCompany($other, $company))->assertForbidden();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$project->id}/comments/$id", [], actingInCompany($author, $company))->assertNoContent();

    expect(getJson("/api/v1/projects/{$project->id}/comments", actingInCompany($author, $company))->json('data'))->toBe([])
        ->and(inCompany($company, fn () => ProjectComment::query()->withTrashed()->findOrFail($id)->deleted_by))->toBe($author->id)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'project.comment_deleted')->count()))->toBe(1);
});

test('an owner and an admin can delete anyone\'s comment', function (string $role) {
    $company = makeCompany();
    $author = memberOf($company);
    $project = makeProject($company, ['people' => [$author]]);
    $id = jsonString(postJson("/api/v1/projects/{$project->id}/comments", ['body' => 'theirs'], actingInCompany($author, $company))->assertCreated(), 'data.id');
    app('auth')->forgetGuards();

    deleteJson("/api/v1/projects/{$project->id}/comments/$id", [], actingInCompany(memberOf($company, $role), $company))->assertNoContent();
})->with(['owner', 'admin']);

test('a comment of another project cannot be deleted through this one (404)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $one = makeProject($company);
    $two = makeProject($company);
    $id = jsonString(postJson("/api/v1/projects/{$two->id}/comments", ['body' => 'x'], actingInCompany($owner, $company))->assertCreated(), 'data.id');

    deleteJson("/api/v1/projects/{$one->id}/comments/$id", [], actingInCompany($owner, $company))->assertNotFound();
});

test('a blank or too long comment is refused', function (string $body) {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);

    postJson("/api/v1/projects/{$project->id}/comments", ['body' => $body], actingInCompany($member, $company))->assertStatus(422);
})->with(['   ', str_repeat('a', 5001)]);

test('a link without a scheme gets https; label optional; removal keeps the row', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    $headers = actingInCompany($member, $company);

    postJson("/api/v1/projects/{$project->id}/links", ['label' => 'Reel', 'url' => 'vimeo.com/123'], $headers)->assertOk()
        ->assertJsonPath('data.links.0.url', 'https://vimeo.com/123')->assertJsonPath('data.links.0.label', 'Reel');
    $response = postJson("/api/v1/projects/{$project->id}/links", ['url' => 'http://example.test/bible'], $headers)->assertOk();
    $id = jsonString($response, 'data.links.0.id');

    deleteJson("/api/v1/projects/{$project->id}/links/$id", [], $headers)->assertOk()->assertJsonCount(1, 'data.links');

    // Ordered as the file's other activity checks are (P4 run 3 board: without an ORDER BY, Postgres
    // returned these rows in another order once; the assertion itself is unchanged).
    expect(DB::table('project_links')->count())->toBe(2)
        ->and(inCompany($company, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->pluck('event')->all()))->toBe(['project.link_added', 'project.link_added', 'project.link_removed']);
});

test('javascript:, data:, ftp: and addresses without a host are refused', function (string $url) {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);

    postJson("/api/v1/projects/{$project->id}/links", ['url' => $url], actingInCompany($member, $company))
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['url']]]);
})->with(['javascript:alert(1)', 'data:text/html,hi', 'ftp://example.test/x', 'https://', 'mailto:a@example.test']);

test('the 51st link is refused', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    inCompany($company, function () use ($project) {
        foreach (range(1, 50) as $i) {
            ProjectLink::query()->create(['project_id' => $project->id, 'url' => "https://example.test/$i", 'position' => $i]);
        }
    });

    postJson("/api/v1/projects/{$project->id}/links", ['url' => 'https://example.test/51'], actingInCompany($member, $company))->assertStatus(422);
});

test('an archived project refuses ticks, comments and links (409 project_archived)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $project = makeProject($company);
    $headers = actingInCompany($owner, $company);
    $commentId = jsonString(postJson("/api/v1/projects/{$project->id}/comments", ['body' => 'x'], $headers), 'data.id');
    inCompany($company, fn () => Project::query()->find($project->id)?->delete());

    putJson("/api/v1/projects/{$project->id}/checklist/dev_deck", ['done' => true], $headers)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    postJson("/api/v1/projects/{$project->id}/comments", ['body' => 'y'], $headers)->assertStatus(409);
    deleteJson("/api/v1/projects/{$project->id}/comments/$commentId", [], $headers)->assertStatus(409);
    postJson("/api/v1/projects/{$project->id}/links", ['url' => 'https://example.test'], $headers)->assertStatus(409);
    getJson("/api/v1/projects/{$project->id}/comments", $headers)->assertOk()->assertJsonPath('data.0.canDelete', false);
});

test('an external cannot reach the checklist, comments or links (404)', function () {
    $company = makeCompany();
    $project = makeProject($company);
    $headers = actingInCompany(memberOf($company, 'external'), $company);

    putJson("/api/v1/projects/{$project->id}/checklist/dev_deck", ['done' => true], $headers)->assertNotFound();
    getJson("/api/v1/projects/{$project->id}/comments", $headers)->assertNotFound();
    postJson("/api/v1/projects/{$project->id}/comments", ['body' => 'x'], $headers)->assertNotFound();
    postJson("/api/v1/projects/{$project->id}/links", ['url' => 'https://example.test'], $headers)->assertNotFound();
});
