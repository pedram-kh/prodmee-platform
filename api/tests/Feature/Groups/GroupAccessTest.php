<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectGroup;
use App\Domain\Slate\Sicala\Tools\GetProject;
use App\Domain\Slate\Sicala\Tools\SearchProjects;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Group;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Database\QueryException;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| CH-008, G3 (the heart): a group added to a project gives its people the same access as being added
| one by one; leaving the group ends it unless they are on the project themself. C1: a removed group
| gives nothing. C2: a disabled membership, or one turned external, gets nothing through a group from
| that moment. Every route and Sícala's reads go through OnProject.
*/

/**
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function groupTool(string $tool, User $user, Company $company, array $arguments): array
{
    return asMemberOf($company, $user, function () use ($tool, $user, $company, $arguments): array {
        $instance = app($tool);
        assert($instance instanceof Tool);

        return $instance->run($arguments, toolContext($user, $company));
    });
}

/** @return list<string> titles on the board/list for this person */
function groupListed(User $user, Company $company): array
{
    app('auth')->forgetGuards();

    /** @var list<string> */
    return getJson('/api/v1/projects', actingInCompany($user, $company))->assertOk()->collect('data')->pluck('title')->sort()->values()->all();
}

/** Whether this person reaches the project everywhere it can be reached (true) or nowhere (false). */
function groupReaches(User $user, Company $company, Project $project): bool
{
    app('auth')->forgetGuards();
    $headers = actingInCompany($user, $company);
    $listed = in_array($project->title, groupListed($user, $company), true);
    app('auth')->forgetGuards();
    $page = getJson("/api/v1/projects/{$project->id}", $headers)->status();
    $people = getJson("/api/v1/projects/{$project->id}/people", $headers)->status();
    $documents = getJson("/api/v1/projects/{$project->id}/documents", $headers)->status();
    /** @var list<array<string, mixed>> $found */
    $found = groupTool(SearchProjects::class, $user, $company, [])['projects'];
    $searched = collect($found)->contains(fn (array $p) => ($p['id'] ?? null) === $project->id);
    try {
        groupTool(GetProject::class, $user, $company, ['projectId' => $project->id]);
        $read = true;
    } catch (Throwable) {
        $read = false;
    }
    $all = [$listed, $page === 200, $people === 200, $documents === 200, $searched, $read];
    $some = array_unique($all);
    expect($some)->toHaveCount(1, 'every way in agrees: '.json_encode($all));

    return $all[0];
}

test('a member in a group on a project reaches it everywhere: board, page, people, documents, Sícala', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry']);
    makeProject($company, ['title' => 'Elsewhere']);
    $group = makeGroup($company, 'Mexico', $mia);

    expect(groupReaches($mia, $company, $project))->toBeFalse();
    groupOnProject($project, $group);
    expect(groupReaches($mia, $company, $project))->toBeTrue()
        ->and(groupListed($mia, $company))->toBe(['Ferry']);
    // Editing as a member on it: the same as one added one by one.
    app('auth')->forgetGuards();
    patchJson("/api/v1/projects/{$project->id}", ['title' => 'Ferry 2'], actingInCompany($mia, $company))->assertOk();
});

test('leaving the group ends it; also on the project themself keeps it', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $leo = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$leo]]);
    $group = makeGroup($company, 'Mexico', $mia, $leo);
    groupOnProject($project, $group);
    $owner = memberOf($company, 'owner');

    foreach ([$mia, $leo] as $person) {
        app('auth')->forgetGuards();
        deleteJson("/api/v1/company/groups/{$group->id}/members/{$person->id}", [], actingInCompany($owner, $company))->assertOk();
    }

    expect(groupReaches($mia, $company, $project))->toBeFalse()
        ->and(groupReaches($leo, $company, $project))->toBeTrue();
});

test('the group taken off the project ends it', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry']);
    $group = makeGroup($company, 'Mexico', $mia);
    groupOnProject($project, $group);
    $owner = memberOf($company, 'owner');

    deleteJson("/api/v1/projects/{$project->id}/groups/{$group->id}", [], actingInCompany($owner, $company))->assertOk();

    expect(groupReaches($mia, $company, $project))->toBeFalse();
});

test('C1: a removed (soft-deleted) group gives nothing, though its rows stay', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry']);
    $group = makeGroup($company, 'Mexico', $mia);
    groupOnProject($project, $group);
    $owner = memberOf($company, 'owner');
    expect(groupReaches($mia, $company, $project))->toBeTrue();

    app('auth')->forgetGuards();
    deleteJson("/api/v1/company/groups/{$group->id}", [], actingInCompany($owner, $company))->assertOk()->assertJsonCount(0, 'data');

    inCompany($company, function () use ($group): void {
        expect(Group::query()->withTrashed()->find($group->id)?->trashed())->toBeTrue()
            ->and(ProjectGroup::query()->where('group_id', $group->id)->count())->toBe(1);
    });
    expect(groupReaches($mia, $company, $project))->toBeFalse();
});

test('C2: a disabled membership gets nothing through a group from that moment', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry']);
    groupOnProject($project, makeGroup($company, 'Mexico', $mia));
    $owner = memberOf($company, 'owner');
    expect(groupReaches($mia, $company, $project))->toBeTrue();

    app('auth')->forgetGuards();
    postJson('/api/v1/company/members/'.membershipOf($company, $mia)->id.'/disable', [], actingInCompany($owner, $company))->assertOk();

    // The company door refuses her; and she is no longer on the project for anyone else either.
    app('auth')->forgetGuards();
    getJson('/api/v1/projects', actingInCompany($mia, $company))->assertForbidden();
    app('auth')->forgetGuards();
    $people = getJson("/api/v1/projects/{$project->id}/people", actingInCompany($owner, $company))->assertOk()->collect('data')->pluck('id')->all();
    expect($people)->not->toContain($mia->id);
});

test('C2: a member turned external leaves every group in the same change, and gets nothing through one', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry']);
    $group = makeGroup($company, 'Mexico', $mia);
    groupOnProject($project, $group);
    $owner = memberOf($company, 'owner');

    app('auth')->forgetGuards();
    patchJson('/api/v1/company/members/'.membershipOf($company, $mia)->id, ['role' => 'external'], actingInCompany($owner, $company))->assertOk();

    expect(groupReaches($mia, $company, $project))->toBeFalse();
    app('auth')->forgetGuards();
    expect(getJson('/api/v1/company/groups', actingInCompany($owner, $company))->json('data.0.people'))->toBe([]);
});

test('C2: even with its row left in a group, an external gets nothing through it (the helper reads the role)', function () {
    $company = makeCompany();
    $eva = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry']);
    groupOnProject($project, makeGroup($company, 'Mexico', $eva));
    // The role changed underneath, without the action's clean-up (as a bug or a direct write would).
    inCompany($company, fn () => Membership::query()->where('user_id', $eva->id)->update(['role' => 'external']));

    expect(groupReaches($eva, $company, $project))->toBeFalse();
});

test('owners and admins see every project anyway; another company\'s group never reaches', function () {
    $company = makeCompany();
    $other = makeCompany();
    $owner = memberOf($company, 'owner');
    $project = makeProject($company, ['title' => 'Ferry']);
    expect(groupListed($owner, $company))->toBe(['Ferry']);

    // A person of the other company in the other company's group, and that group pointed at this
    // project: the database refuses the row (both sides must be one company).
    $sam = memberOf($other);
    $theirs = makeGroup($other, 'Norte', $sam);
    expect(fn () => inCompany($other, fn () => ProjectGroup::query()->create(['project_id' => $project->id, 'group_id' => $theirs->id])))
        ->toThrow(QueryException::class);
});
