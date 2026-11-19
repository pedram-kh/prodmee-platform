<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Projects: create, read, change, list, search, filter, archive and restore (P2-01, D3, D6; P14).
*/

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function newProject(array $overrides = []): array
{
    return $overrides + ['title' => 'The Invisible Border', 'format' => ['code' => 'series']];
}

/** @return list<string> event codes recorded in the company, oldest first */
function companyEvents(string $companyId): array
{
    return array_values(array_map(textOf(...), inCompany($companyId, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->pluck('event')->all())));
}

test('a member creates a project at the Idea stage, recorded as project.created', function () {
    $company = makeCompany();
    $member = memberOf($company, 'member', ['name' => 'Elena']);

    $response = postJson('/api/v1/projects', newProject([
        'logline' => 'A prosecutor pulls one thread.',
        'genre' => ['code' => 'thriller'],
        'origin' => 'external',
        'budgetTier' => '5_10m',
    ]), actingInCompany($member, $company))->assertCreated();

    expect($response->json('data.stage'))->toBe('idea')
        ->and($response->json('data.format'))->toBe(['code' => 'series', 'optionId' => null, 'name' => null, 'hidden' => false])
        ->and($response->json('data.genre.code'))->toBe('thriller')
        ->and($response->json('data.origin'))->toBe('external')
        ->and($response->json('data.budgetTier'))->toBe('5_10m')
        ->and($response->json('data.createdBy'))->toBe(['id' => $member->id, 'name' => 'Elena'])
        ->and($response->json('data.checklist'))->toBe(['done' => 0, 'total' => 27, 'items' => []])
        ->and($response->json('data.can'))->toBe(['update' => true, 'comment' => true, 'managePeople' => false, 'managePartners' => false, 'managePartnerPeople' => false, 'leave' => false, 'archive' => false, 'restore' => false, 'manageDocuments' => true, 'removeCover' => false, 'autofill' => true, 'share' => true, 'seeBudget' => true, 'editBudget' => true, 'seeShortlist' => true, 'editShortlist' => true, 'editPrepro' => true, 'seeMedia' => true, 'manageDistribution' => true])
        ->and(companyEvents($company->id))->toBe(['project.created']);
});

test('a title and a format are required, and the stage cannot be given', function (array $body, string $field) {
    $company = makeCompany();
    $member = memberOf($company);

    postJson('/api/v1/projects', $body, actingInCompany($member, $company))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with([
    'no title' => [['format' => ['code' => 'series']], 'title'],
    'blank title' => [['title' => '   ', 'format' => ['code' => 'series']], 'title'],
    'no format' => [['title' => 'X'], 'format'],
    'both format kinds' => [['title' => 'X', 'format' => ['code' => 'series', 'optionId' => '019a0000-0000-7000-8000-000000000000']], 'format'],
    'neither format kind' => [['title' => 'X', 'format' => []], 'format'],
    'a stage' => [['title' => 'X', 'format' => ['code' => 'series'], 'stage' => 'production'], 'stage'],
    'origin content' => [['title' => 'X', 'format' => ['code' => 'series'], 'origin' => 'content'], 'origin'],
    'free-text format' => [['title' => 'X', 'format' => ['code' => 'Series · Drama']], 'format.code'],
    'unknown genre' => [['title' => 'X', 'format' => ['code' => 'series'], 'genre' => ['code' => 'telenovela']], 'genre.code'],
    'unknown budget' => [['title' => 'X', 'format' => ['code' => 'series'], 'budgetTier' => '$$$'], 'budgetTier'],
    'long logline' => [['title' => 'X', 'format' => ['code' => 'series'], 'logline' => str_repeat('a', 601)], 'logline'],
]);

test('PATCH changes only the given fields, records their names, and refuses the stage', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member], 'title' => 'Old', 'logline' => 'Keep me']);
    $headers = actingInCompany($member, $company);

    patchJson("/api/v1/projects/{$project->id}", ['title' => 'New', 'whyNow' => 'Because', 'genre' => ['code' => 'drama']], $headers)
        ->assertOk()->assertJsonPath('data.title', 'New')->assertJsonPath('data.logline', 'Keep me')->assertJsonPath('data.whyNow', 'Because');
    patchJson("/api/v1/projects/{$project->id}", ['stage' => 'production'], $headers)->assertStatus(422);
    // The same values again change and record nothing.
    patchJson("/api/v1/projects/{$project->id}", ['title' => 'New'], $headers)->assertOk();

    $row = inCompany($company, fn () => CompanyActivity::query()->where('event', 'project.updated')->sole());
    expect($row->properties)->toBe(['fields' => ['title', 'genre', 'why_now']])
        ->and($row->subject_id)->toBe($project->id)
        ->and(inCompany($company, fn () => Project::query()->find($project->id)?->stage))->toBe('idea');
});

test('the list shows the company\'s live projects, the most recently moved first', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $first = makeProject($company, ['people' => [$member], 'title' => 'First']);
    $second = makeProject($company, ['people' => [$member], 'title' => 'Second']);
    $archived = makeProject($company, ['people' => [$member], 'title' => 'Archived']);
    inCompany($company, function () use ($first, $archived) {
        DB::table('projects')->where('id', $first->id)->update(['stage_changed_at' => now()->addMinute()]);
        Project::query()->find($archived->id)?->delete();
    });

    $titles = getJson('/api/v1/projects', actingInCompany($member, $company))->assertOk()->collect('data')->pluck('title')->all();

    expect($titles)->toBe(['First', 'Second']);
});

test('archived projects are listed only with filter[archived]=only', function () {
    $company = makeCompany();
    $member = memberOf($company);
    makeProject($company, ['people' => [$member], 'title' => 'Live']);
    $archived = makeProject($company, ['people' => [$member], 'title' => 'Gone']);
    inCompany($company, fn () => Project::query()->find($archived->id)?->delete());

    $response = getJson('/api/v1/projects?filter[archived]=only', actingInCompany($member, $company))->assertOk();

    expect($response->collect('data')->pluck('title')->all())->toBe(['Gone'])
        ->and($response->json('data.0.archivedAt'))->not->toBeNull();
});

test('each filter narrows the list', function (string $query, array $expected) {
    $company = makeCompany();
    $member = memberOf($company);
    makeProject($company, ['people' => [$member], 'title' => 'Alpha', 'format' => 'film', 'genre' => 'drama', 'origin' => 'external', 'budget_tier' => '1_3m', 'stage' => 'packaging']);
    makeProject($company, ['people' => [$member], 'title' => 'Beta', 'format' => 'series', 'genre' => 'comedy', 'logline' => 'A heist in Lisbon']);
    makeProject($company, ['people' => [$member], 'title' => 'Gamma', 'format' => 'series', 'tagline' => 'Lisbon nights']);

    $titles = getJson("/api/v1/projects?$query&sort=title", actingInCompany($member, $company))->assertOk()->collect('data')->pluck('title')->all();

    expect($titles)->toBe($expected);
})->with([
    'stage' => ['filter[stage]=packaging', ['Alpha']],
    'format' => ['filter[format]=series', ['Beta', 'Gamma']],
    'genre' => ['filter[genre]=comedy', ['Beta']],
    'origin' => ['filter[origin]=external', ['Alpha']],
    'budget' => ['filter[budgetTier]=1_3m', ['Alpha']],
    'search in the title' => ['filter[q]=alp', ['Alpha']],
    'search in the logline and tagline' => ['filter[q]=lisbon', ['Beta', 'Gamma']],
    'every word must match' => ['filter[q]=lisbon%20heist', ['Beta']],
    'no match' => ['filter[q]=zzz', []],
]);

test('a % or _ in the search is taken literally', function () {
    $company = makeCompany();
    $member = memberOf($company);
    makeProject($company, ['people' => [$member], 'title' => '100% Real']);
    makeProject($company, ['people' => [$member], 'title' => 'Plain']);
    makeProject($company, ['people' => [$member], 'title' => 'snake_case']);

    $headers = actingInCompany($member, $company);
    expect(getJson('/api/v1/projects?filter[q]='.urlencode('%'), $headers)->collect('data')->pluck('title')->all())->toBe(['100% Real'])
        ->and(getJson('/api/v1/projects?filter[q]='.urlencode('_'), $headers)->collect('data')->pluck('title')->all())->toBe(['snake_case']);
});

test('the cursor pages without repeats', function () {
    $company = makeCompany();
    $member = memberOf($company);
    foreach (range(1, 5) as $i) {
        makeProject($company, ['people' => [$member], 'title' => "P$i"]);
    }
    $headers = actingInCompany($member, $company);

    $seen = [];
    $cursor = null;
    do {
        $page = getJson('/api/v1/projects?limit=2'.($cursor ? "&cursor=$cursor" : ''), $headers)->assertOk();
        $seen = [...$seen, ...$page->collect('data')->pluck('id')->all()];
        $cursor = $page->json('meta.nextCursor');
    } while (is_string($cursor));

    expect($seen)->toHaveCount(5)->and(array_unique(array_map(textOf(...), $seen)))->toHaveCount(5);
});

test('an owner archives and restores a project; it keeps its stage; each is recorded once', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $project = makeProject($company, ['stage' => 'financing']);
    $headers = actingInCompany($owner, $company);

    postJson("/api/v1/projects/{$project->id}/archive", [], $headers)->assertOk()
        ->assertJsonPath('data.can', ['update' => false, 'comment' => true, 'managePeople' => false, 'managePartners' => true, 'managePartnerPeople' => false, 'leave' => false, 'archive' => false, 'restore' => true, 'manageDocuments' => false, 'removeCover' => false, 'autofill' => false, 'share' => false, 'seeBudget' => true, 'editBudget' => false, 'seeShortlist' => true, 'editShortlist' => false, 'editPrepro' => false, 'seeMedia' => true, 'manageDistribution' => true]);
    postJson("/api/v1/projects/{$project->id}/archive", [], $headers)->assertOk();
    getJson("/api/v1/projects/{$project->id}", $headers)->assertOk()->assertJsonPath('data.stage', 'financing');
    postJson("/api/v1/projects/{$project->id}/restore", [], $headers)->assertOk()
        ->assertJsonPath('data.archivedAt', null)->assertJsonPath('data.stage', 'financing');

    expect(companyEvents($company->id))->toBe(['project.archived', 'project.restored']);
});

test('an archived project is readable and refuses changes (409 project_archived)', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    inCompany($company, fn () => Project::query()->find($project->id)?->delete());

    $headers = actingInCompany($member, $company);
    getJson("/api/v1/projects/{$project->id}", $headers)->assertOk();
    patchJson("/api/v1/projects/{$project->id}", ['title' => 'X'], $headers)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
});

test('the meta endpoint lists the codes in config order', function () {
    $company = makeCompany();
    $member = memberOf($company);

    /** @var array{stages: list<string>, formats: list<string>, genres: list<string>, origins: list<string>, checklist: list<array{items: list<string>}>, limits: array<string, int>} $data */
    $data = getJson('/api/v1/slate/meta', actingInCompany($member, $company))->assertOk()->json('data');

    expect($data['stages'])->toBe(config('prodmee.slate.stages'))
        ->and($data['formats'])->toHaveCount(8)->toContain('other')
        ->and($data['genres'])->toHaveCount(24)->toContain('coming_of_age')
        ->and($data['origins'])->toBe(['internal', 'external'])
        ->and(collect($data['checklist'])->pluck('items')->flatten()->all())->toHaveCount(27)
        ->and($data['limits'])->toBe(['linksPerProject' => 50, 'optionsPerKind' => 50, 'board' => 500]);
});

test('the meta fixture shared with the web equals the endpoint', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $fixture = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/contracts/slate-meta.json'), true);

    expect(getJson('/api/v1/slate/meta', actingInCompany($member, $company))->json('data'))->toBe($fixture);
});

test('the company activity page names a project by its title', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    postJson('/api/v1/projects', newProject(['title' => 'Named']), actingInCompany($owner, $company))->assertCreated();

    getJson('/api/v1/company/activity', actingInCompany($owner, $company))->assertOk()
        ->assertJsonPath('data.0.event', 'project.created')->assertJsonPath('data.0.subject.label', 'Named');
});

test('a company option can be chosen and is shown with its name', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $option = inCompany($company, fn () => CompanyProjectFormat::query()->create(['name' => 'Telenovela']));

    postJson('/api/v1/projects', newProject(['format' => ['optionId' => $option->id]]), actingInCompany($member, $company))
        ->assertCreated()->assertJsonPath('data.format', ['code' => null, 'optionId' => $option->id, 'name' => 'Telenovela', 'hidden' => false]);
});

test('P2-02 D3: the creator is on the project they create, in the same transaction', function () {
    $company = makeCompany();
    $member = memberOf($company);

    $id = jsonString(postJson('/api/v1/projects', newProject(), actingInCompany($member, $company))->assertCreated(), 'data.id');

    expect(inCompany($company, fn () => ProjectMember::query()->where('project_id', $id)->pluck('user_id')->all()))->toBe([$member->id]);
});
