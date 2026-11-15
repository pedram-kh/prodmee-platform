<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Sicala\Tools\GetProject;
use App\Domain\Slate\Sicala\Tools\SearchProjects;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| Sícala's Slate read tools and the project on screen (P2-01, D8, C7). The tools run as the person,
| inside the current company, through ProjectAccess and the project policy: the same visibility as
| the routes. Labels, not codes.
*/

/**
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function runSlateTool(string $tool, User $user, Company $company, array $arguments): array
{
    return asMemberOf($company, $user, function () use ($tool, $user, $company, $arguments): array {
        $instance = app($tool);
        assert($instance instanceof Tool);

        return $instance->run($arguments, toolContext($user, $company));
    });
}

/**
 * The projects search_projects found.
 *
 * @param  array<string, mixed>  $arguments
 * @return Collection<int, array<string, mixed>>
 */
function foundProjects(User $user, Company $company, array $arguments = []): Collection
{
    /** @var list<array<string, mixed>> $projects */
    $projects = runSlateTool(SearchProjects::class, $user, $company, $arguments)['projects'];

    return collect($projects);
}

/**
 * What get_project returned.
 *
 * @return array<string, mixed>
 */
function readProject(User $user, Company $company, string $projectId): array
{
    /** @var array<string, mixed> $project */
    $project = runSlateTool(GetProject::class, $user, $company, ['projectId' => $projectId])['project'];

    return $project;
}

test('search_projects finds the company\'s projects with labels in the person\'s language', function () {
    $company = makeCompany();
    $member = memberOf($company, 'member', ['locale' => 'es']);
    $genre = inCompany($company, fn () => CompanyProjectGenre::query()->create(['name' => 'Wuxia']));
    makeProject($company, ['people' => [$member], 'title' => 'La frontera', 'stage' => 'packaging', 'format' => 'film', 'genre' => 'crime', 'budget_tier' => '5_10m']);
    makeProject($company, ['people' => [$member], 'title' => 'Espadas', 'format' => 'series', 'genre_option_id' => $genre->id]);

    $result = foundProjects($member, $company, ['query' => 'frontera']);
    $all = foundProjects($member, $company)->keyBy('title');

    expect($result)->toHaveCount(1)
        ->and($result->first())->toMatchArray(['title' => 'La frontera', 'stage' => 'Empaquetado', 'format' => 'Película', 'genre' => 'Policíaco', 'budget' => '$5–10M', 'checklist' => '0/27'])
        ->and(data_get($all, 'Espadas.genre'))->toBe('Wuxia')
        ->and(data_get($all, 'Espadas.format'))->toBe('Serie');
});

test('search_projects matches a format by code, label or company name, exactly', function () {
    $company = makeCompany();
    $member = memberOf($company);
    makeProject($company, ['people' => [$member], 'title' => 'A film', 'format' => 'film']);
    makeProject($company, ['people' => [$member], 'title' => 'A series', 'format' => 'series']);

    $titles = fn (string $format) => foundProjects($member, $company, ['format' => $format])->pluck('title')->all();

    expect($titles('Film'))->toBe(['A film'])
        ->and($titles('película'))->toBe(['A film'])
        ->and($titles('series'))->toBe(['A series'])
        ->and(foundProjects($member, $company, ['format' => 'Fil'])->all())->toBe([]);
});

test('get_project returns the one-pager, the checklist as labels, links and recent comments', function () {
    $company = makeCompany();
    $member = memberOf($company, 'member', ['name' => 'Ana']);
    $project = makeProject($company, ['people' => [$member], 'title' => 'The Border', 'concept' => 'A thriller', 'notes' => 'Find a showrunner']);
    $headers = actingInCompany($member, $company);
    putJson("/api/v1/projects/{$project->id}/checklist/dev_deck", ['done' => true], $headers)->assertOk();
    postJson("/api/v1/projects/{$project->id}/comments", ['body' => 'Strong logline'], $headers)->assertCreated();
    postJson("/api/v1/projects/{$project->id}/links", ['label' => 'Bible', 'url' => 'drive.example.test/bible'], $headers)->assertOk();

    $p = readProject($member, $company, $project->id);

    expect(data_get($p, 'title'))->toBe('The Border')
        ->and(data_get($p, 'stage'))->toBe('Idea')
        ->and(data_get($p, 'format'))->toBe('Series')
        ->and(data_get($p, 'concept'))->toBe('A thriller')
        ->and(data_get($p, 'internalNotes'))->toBe('Find a showrunner')
        ->and(data_get($p, 'checklist.done'))->toBe(1)
        ->and(data_get($p, 'checklist.doneItems'))->toBe(['Deck'])
        ->and(data_get($p, 'checklist.pendingItems'))->toHaveCount(26)->toContain('Bible')
        ->and(data_get($p, 'links'))->toBe([['label' => 'Bible', 'url' => 'https://drive.example.test/bible']])
        ->and(data_get($p, 'recentComments.0.author'))->toBe('Ana')
        ->and(data_get($p, 'recentComments.0.text'))->toBe('Strong logline');
});

test('P2-02: search_projects and get_project for a member, an external and an owner', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga']);
    $member = memberOf($company);
    $external = memberOf($company, 'external');
    $shared = makeProject($company, ['title' => 'Shared', 'notes' => 'Secret note', 'budget_tier' => '5_10m', 'origin' => 'external', 'people' => [$member, $external]]);
    makeProject($company, ['title' => 'Owners only', 'budget_tier' => '1_3m']);
    inCompany($company, fn () => ProjectComment::query()->create(['project_id' => $shared->id, 'author_id' => $owner->id, 'body' => 'internal']));

    $titles = fn (User $u) => foundProjects($u, $company)->pluck('title')->sort()->values()->all();
    expect($titles($owner))->toBe(['Owners only', 'Shared'])
        ->and($titles($member))->toBe(['Shared'])
        ->and($titles($external))->toBe(['Shared'])
        ->and(foundProjects($member, $company)->first()['budget'] ?? null)->toBe('$5–10M')
        // Walk F6: the hidden key is left out, not null, so Sícala never reports it as empty.
        ->and(foundProjects($external, $company)->first())->not->toHaveKey('budget')
        ->and(foundProjects($external, $company)->first())->toHaveKeys(['title', 'stage', 'checklist']);

    $inside = readProject($member, $company, $shared->id);
    $outside = readProject($external, $company, $shared->id);
    expect(data_get($inside, 'internalNotes'))->toBe('Secret note')
        ->and(data_get($inside, 'recentComments'))->toHaveCount(1)
        ->and(data_get($outside, 'title'))->toBe('Shared')
        ->and($outside)->not->toHaveKeys(['internalNotes'])
        ->and($outside)->not->toHaveKeys(['budget'])
        ->and($outside)->not->toHaveKeys(['origin'])
        ->and($outside)->not->toHaveKeys(['recentComments'])
        ->and(array_keys($outside))->toBe(['id', 'title', 'archived', 'stage', 'format', 'genre', 'language', 'episodes', 'territory', 'logline', 'tagline', 'concept', 'whyNow', 'references', 'castAndTalent', 'packaging', 'people', 'checklist', 'links'])
        ->and(data_get($outside, 'people'))->toBe([['name' => $member->name, 'external' => false], ['name' => $external->name, 'external' => true]])
        ->and(json_encode($outside))->not->toContain('Secret note');
    $ownersOnly = makeProject($company, ['title' => 'Later']);
    expect(fn () => readProject($member, $company, $ownersOnly->id))->toThrow(ToolFailed::class, 'sicala.tool.not_found')
        ->and(data_get(readProject($owner, $company, $ownersOnly->id), 'title'))->toBe('Later');
});

test('P2-02 half 2: a partner finds and reads a shared project, with the budget, without notes or comments (read) and with them (edit, comments only)', function (string $access) {
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    $shared = makeProject($acme, ['title' => 'Shared', 'notes' => 'Secret note', 'origin' => 'external', 'budget_tier' => '5_10m']);
    makeProject($acme, ['title' => 'Acme only']);
    inCompany($acme, fn () => ProjectComment::query()->create(['project_id' => $shared->id, 'body' => 'internal']));
    makePartnership($shared, $beta, $access);

    $found = foundProjects($bea, $beta);
    $read = readProject($bea, $beta, $shared->id);

    expect($found->pluck('title')->all())->toBe(['Shared'])
        ->and($found->first())->toHaveKey('budget', '$5–10M')
        ->and($found->first())->toHaveKey('sharedBy', 'Acme')
        ->and(array_keys($read))->toContain('budget')
        ->and(array_key_exists('internalNotes', $read) || array_key_exists('origin', $read))->toBeFalse()
        ->and(data_get($read, 'sharedBy'))->toBe('Acme')
        ->and(array_key_exists('recentComments', $read))->toBe($access === 'edit')
        ->and(json_encode($read))->not->toContain('Secret note');
})->with(['read', 'edit']);

test('P2-02 half 2: a third company\'s search and get find nothing of a shared project', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $third = makeCompany();
    $carl = memberOf($third, 'owner');
    $shared = makeProject($acme, ['title' => 'Shared']);
    makePartnership($shared, $beta, 'edit');

    expect(foundProjects($carl, $third)->all())->toBe([])
        ->and(fn () => readProject($carl, $third, $shared->id))->toThrow(ToolFailed::class, 'sicala.tool.not_found');
});

test('an external on no project gets an empty search and not_found', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $project = makeProject($company);

    expect(foundProjects($external, $company)->all())->toBe([])
        ->and(fn () => readProject($external, $company, $project->id))->toThrow(ToolFailed::class, 'sicala.tool.not_found');
});

test('another company\'s project, or a made-up id, is not_found; same person, other company', function () {
    $a = makeCompany();
    $b = makeCompany();
    $person = memberOf($a, 'owner');
    addMember($b, $person, 'owner');
    $projectOfA = makeProject($a, ['title' => 'Only A']);

    expect(fn () => readProject($person, $b, $projectOfA->id))->toThrow(ToolFailed::class, 'sicala.tool.not_found')
        ->and(fn () => readProject($person, $b, 'not-a-uuid'))->toThrow(ToolFailed::class)
        ->and(foundProjects($person, $b, ['query' => 'Only'])->all())->toBe([])
        ->and(data_get(readProject($person, $a, $projectOfA->id), 'title'))->toBe('Only A');
});

/** The context message of the fake model's first request, decoded. */
function contextOfFirstRequest(FakeProvider $fake): mixed
{
    $context = Arr::last($fake->requests[0]->messages);
    $text = data_get($context, 'content.0.text');
    $text = is_string($text) ? $text : '';

    return json_decode(substr($text, (int) strpos($text, '{')), true);
}

test('the context includes currentProject only when the person can see it', function (string $role, bool $on, bool $sees) {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'Noted.']]]);
    $company = makeCompany();
    $person = memberOf($company, $role);
    $project = makeProject($company, ['title' => 'On screen', 'stage' => 'financing', 'people' => $on ? [$person] : []]);
    $headers = actingInCompany($person, $company);
    $id = sicalaConversation($headers, '/api/v1/company/sicala');

    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'What is this?', 'screen' => 'project', 'projectId' => $project->id], $headers)->assertOk()->streamedContent();

    expect(data_get(contextOfFirstRequest($fake), 'currentProject'))
        ->toBe($sees ? ['id' => $project->id, 'title' => 'On screen', 'stage' => 'financing', 'archived' => false] : null);
})->with([
    'member on it' => ['member', true, true],
    'member not on it' => ['member', false, false],
    'external on it' => ['external', true, true],
    'external not on it' => ['external', false, false],
    'owner not on it' => ['owner', false, true],
]);

test('another company\'s project id in the message adds nothing to the context', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'Noted.']]]);
    $a = makeCompany();
    $b = makeCompany();
    $person = memberOf($b, 'owner');
    $projectOfA = makeProject($a, ['title' => 'Secret']);
    $headers = actingInCompany($person, $b);
    $id = sicalaConversation($headers, '/api/v1/company/sicala');

    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Hi', 'projectId' => $projectOfA->id], $headers)->assertOk()->streamedContent();

    expect(data_get(contextOfFirstRequest($fake), 'currentProject'))->toBeNull()
        ->and(json_encode($fake->requests[0]->messages))->not->toContain('Secret');
});
