<?php

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;

/*
| The people filter and the people on cards (P2-02, D12, P8, P9; TD-053): AND over the people
| given; the choices are the people on projects the viewer can see; never emails.
*/

/**
 * @param  array<string, string>  $headers
 * @param  array<string, mixed>  $filter
 * @return list<string>
 */
function filteredTitles(array $headers, array $filter): array
{
    /** @var list<string> */
    return getJson('/api/v1/projects?'.http_build_query(['filter' => $filter]), $headers)->assertOk()->collect('data')->pluck('title')->sort()->values()->all();
}

test('the people filter is AND: every person given is on the project', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $lee = memberOf($company);
    makeProject($company, ['title' => 'Both', 'people' => [$mia, $lee]]);
    makeProject($company, ['title' => 'Mia', 'people' => [$mia]]);
    makeProject($company, ['title' => 'Lee', 'people' => [$lee]]);
    makeProject($company, ['title' => 'Nobody']);
    $headers = actingInCompany($owner, $company);

    expect(filteredTitles($headers, ['people' => [$mia->id]]))->toBe(['Both', 'Mia'])
        ->and(filteredTitles($headers, ['people' => [$mia->id, $lee->id]]))->toBe(['Both'])
        ->and(filteredTitles($headers, ['people' => [$mia->id], 'q' => 'Mia']))->toBe(['Mia']);
});

test('the filter\'s choices are the people on projects the viewer can see, by name, never emails', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga']);
    $mia = memberOf($company, 'member', ['name' => 'Mia', 'email' => 'mia@example.test']);
    $gus = memberOf($company, 'external', ['name' => 'Gus']);
    $zoe = memberOf($company, 'member', ['name' => 'Zoe']);
    makeProject($company, ['title' => 'Shared', 'people' => [$mia, $gus]]);
    makeProject($company, ['title' => 'Elsewhere', 'people' => [$zoe, $owner]]);

    $names = fn (User $viewer) => getJson('/api/v1/projects/people', actingInCompany($viewer, $company))->assertOk()->collect('data')->pluck('name')->all();
    $asMia = getJson('/api/v1/projects/people', actingInCompany($mia, $company))->assertOk();

    expect($asMia->collect('data')->pluck('name')->all())->toBe(['Gus', 'Mia'])
        ->and($asMia->json('data.0.external'))->toBeTrue()
        ->and((string) $asMia->getContent())->not->toContain('@example.test');
    app('auth')->forgetGuards();
    expect($names($gus))->toBe(['Gus', 'Mia']);
    app('auth')->forgetGuards();
    expect($names($owner))->toBe(['Gus', 'Mia', 'Olga', 'Zoe']);
    app('auth')->forgetGuards();
    expect($names(memberOf($company)))->toBe([]);
});

test('a card has its first four people and the count, in a fixed number of queries', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $people = array_map(fn (int $i) => memberOf($company, 'member', ['name' => "P$i"]), range(1, 6));
    makeProject($company, ['title' => 'Crowded', 'people' => $people]);
    $headers = actingInCompany($owner, $company);

    $card = getJson('/api/v1/projects', $headers)->assertOk();
    expect($card->collect('data.0.people')->pluck('name')->all())->toBe(['P1', 'P2', 'P3', 'P4'])
        ->and($card->json('data.0.peopleCount'))->toBe(6);

    $queries = function () use ($headers): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson('/api/v1/projects', $headers)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $few = $queries();
    foreach (range(1, 5) as $i) {
        makeProject($company, ['title' => "More $i", 'people' => [$people[$i - 1]]]);
    }
    expect($queries())->toBe($few);
});

test('an external\'s origin and budget filters are ignored, so they cannot learn those fields', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $member = memberOf($company);
    makeProject($company, ['title' => 'Shared', 'budget_tier' => '5_10m', 'origin' => 'internal', 'people' => [$external, $member]]);

    expect(filteredTitles(actingInCompany($external, $company), ['budgetTier' => '1_3m']))->toBe(['Shared'])
        ->and(filteredTitles(actingInCompany($external, $company), ['origin' => 'external']))->toBe(['Shared']);
    app('auth')->forgetGuards();
    expect(filteredTitles(actingInCompany($member, $company), ['budgetTier' => '1_3m']))->toBe([])
        ->and(filteredTitles(actingInCompany($member, $company), ['budgetTier' => '5_10m']))->toBe(['Shared']);
});

test('the people filter takes at most 10 user ids', function (mixed $people) {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');

    getJson('/api/v1/projects?'.http_build_query(['filter' => ['people' => $people]]), actingInCompany($owner, $company))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
})->with([
    'not an id' => [['mia']],
    'eleven' => [array_fill(0, 11, '019a0000-0000-7000-8000-000000000000')],
    'not a list' => ['019a0000-0000-7000-8000-000000000000'],
]);
