<?php

use App\Domain\Slate\Models\Project;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| The tenancy suite for the Slate (P2-01, D11; 07-TESTING): a person of company B, sending
| X-Company: B, cannot list, read, change, move, archive, restore, tick, comment on or link company
| A's project, nor delete its comments and links. Each attempt is a 404 and leaves A's rows as they
| were. Raw inserts across companies: SchemaTest. Options: ProjectOptionsTest.
*/

/** @return array{0: Project, 1: string, 2: string, 3: array<string, string>, 4: string} */
function slateOfA(): array
{
    $a = makeCompany(['name' => 'Company A']);
    $b = makeCompany(['name' => 'Company B']);
    $ownerA = memberOf($a, 'owner');
    $project = makeProject($a, ['title' => 'Only in A', 'stage' => 'packaging']);
    $headersA = actingInCompany($ownerA, $a);
    putJson("/api/v1/projects/{$project->id}/checklist/dev_deck", ['done' => true], $headersA)->assertOk();
    $comment = jsonString(postJson("/api/v1/projects/{$project->id}/comments", ['body' => 'A only'], $headersA)->assertCreated(), 'data.id');
    $link = jsonString(postJson("/api/v1/projects/{$project->id}/links", ['url' => 'https://a.example.test'], $headersA)->assertOk(), 'data.links.0.id');
    app('auth')->forgetGuards();

    return [$project, $a->id, $comment, actingInCompany(memberOf($b, 'owner'), $b), $link];
}

test('company B does not see company A\'s projects in its list or search', function () {
    [, , , $headersB] = slateOfA();

    expect(getJson('/api/v1/projects', $headersB)->assertOk()->json('data'))->toBe([])
        ->and(getJson('/api/v1/projects?filter[q]=only', $headersB)->json('data'))->toBe([])
        ->and(getJson('/api/v1/projects?filter[archived]=only', $headersB)->json('data'))->toBe([]);
});

test('company B gets 404 for every route on company A\'s project, and nothing changes', function (string $method, string $path, array $body) {
    [$project, $companyA, $comment, $headersB, $link] = slateOfA();
    $path = str_replace(['{p}', '{c}', '{l}'], [$project->id, $comment, $link], $path);
    $snapshot = fn () => [
        DB::table('projects')->where('id', $project->id)->first(['title', 'stage', 'deleted_at']),
        DB::table('project_checklist_items')->get(['item_key', 'done'])->all(),
        DB::table('project_comments')->get(['body', 'deleted_at'])->all(),
        DB::table('project_links')->get(['url', 'deleted_at'])->all(),
    ];
    $before = $snapshot();

    $response = match ($method) {
        'get' => getJson($path, $headersB),
        'patch' => patchJson($path, $body, $headersB),
        'put' => putJson($path, $body, $headersB),
        'post' => postJson($path, $body, $headersB),
        default => deleteJson($path, $body, $headersB),
    };

    $response->assertNotFound();
    expect($snapshot())->toEqual($before);
})->with([
    'read' => ['get', '/api/v1/projects/{p}', []],
    'change' => ['patch', '/api/v1/projects/{p}', ['title' => 'Taken']],
    'move' => ['post', '/api/v1/projects/{p}/stage', ['from' => 'packaging', 'to' => 'production']],
    'archive' => ['post', '/api/v1/projects/{p}/archive', []],
    'restore' => ['post', '/api/v1/projects/{p}/restore', []],
    'tick' => ['put', '/api/v1/projects/{p}/checklist/dev_bible', ['done' => true]],
    'untick' => ['put', '/api/v1/projects/{p}/checklist/dev_deck', ['done' => false]],
    'list comments' => ['get', '/api/v1/projects/{p}/comments', []],
    'comment' => ['post', '/api/v1/projects/{p}/comments', ['body' => 'B was here']],
    'delete a comment' => ['delete', '/api/v1/projects/{p}/comments/{c}', []],
    'add a link' => ['post', '/api/v1/projects/{p}/links', ['url' => 'https://b.example.test']],
    'remove a link' => ['delete', '/api/v1/projects/{p}/links/{l}', []],
]);
