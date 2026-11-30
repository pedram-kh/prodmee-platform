<?php

use App\Domain\Platform\Models\Notification;
use App\Domain\Tenancy\Models\Group;
use App\Domain\Tenancy\Models\GroupMember;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| CH-008, G1 and G2: owners and admins create, rename and remove groups and put owners, admins and
| members in them; never an external, never another company's person. P5: a member reads only the
| groups they are in; an external reads none. P3: joining a group already on projects tells the
| person once, with the count.
*/

test('owners and admins create, rename and remove groups; a member and an external may not', function (string $role) {
    $company = makeCompany();
    $manager = memberOf($company, $role);
    $headers = actingInCompany($manager, $company);

    $id = jsonString(postJson('/api/v1/company/groups', ['name' => '  Mexico '], $headers)->assertOk()->assertJsonPath('data.0.name', 'Mexico'), 'data.0.id');
    patchJson("/api/v1/company/groups/{$id}", ['name' => 'México'], $headers)->assertOk()->assertJsonPath('data.0.name', 'México');
    deleteJson("/api/v1/company/groups/{$id}", [], $headers)->assertOk()->assertJsonCount(0, 'data');

    foreach (['member', 'external'] as $other) {
        app('auth')->forgetGuards();
        postJson('/api/v1/company/groups', ['name' => 'Spain'], actingInCompany(memberOf($company, $other), $company))->assertForbidden();
    }
    app('auth')->forgetGuards();
    getJson('/api/v1/company/groups', actingInCompany(memberOf($company, 'external'), $company))->assertForbidden();
})->with(['owner', 'admin']);

test('a name is unique among the company\'s live groups, case-insensitive; a removed name is free again', function () {
    $company = makeCompany();
    $headers = actingInCompany(memberOf($company, 'owner'), $company);

    $id = jsonString(postJson('/api/v1/company/groups', ['name' => 'Mexico'], $headers)->assertOk(), 'data.0.id');
    postJson('/api/v1/company/groups', ['name' => 'MEXICO'], $headers)->assertUnprocessable()->assertJsonValidationErrors('name', 'error.fields');
    deleteJson("/api/v1/company/groups/{$id}", [], $headers)->assertOk();
    postJson('/api/v1/company/groups', ['name' => 'Mexico'], $headers)->assertOk()->assertJsonCount(1, 'data');
    // Another company may use the same name.
    $other = makeCompany();
    app('auth')->forgetGuards();
    postJson('/api/v1/company/groups', ['name' => 'Mexico'], actingInCompany(memberOf($other, 'owner'), $other))->assertOk();
});

test('G2: owners, admins and members join a group; an external, a disabled member or another company\'s person never', function () {
    $company = makeCompany();
    $other = makeCompany();
    $headers = actingInCompany(memberOf($company, 'owner'), $company);
    $group = makeGroup($company, 'Mexico');

    foreach (['owner', 'admin', 'member'] as $role) {
        postJson("/api/v1/company/groups/{$group->id}/members", ['membershipId' => membershipOf($company, memberOf($company, $role))->id], $headers)->assertOk();
    }
    $refused = [
        membershipOf($company, memberOf($company, 'external'))->id,
        membershipOf($company, memberOf($company, 'member', [], 'disabled'))->id,
        membershipOf($other, memberOf($other))->id,
    ];
    foreach ($refused as $membershipId) {
        postJson("/api/v1/company/groups/{$group->id}/members", ['membershipId' => $membershipId], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('membershipId', 'error.fields');
    }
    inCompany($company, fn () => expect(GroupMember::query()->count())->toBe(3));
});

test('P5: owners and admins read every group with its people; a member reads only the groups they are in', function () {
    $company = makeCompany();
    $mia = memberOf($company, 'member', ['name' => 'Mia']);
    makeGroup($company, 'Mexico', $mia);
    makeGroup($company, 'Spain');

    expect(getJson('/api/v1/company/groups', actingInCompany(memberOf($company, 'admin'), $company))->assertOk()->collect('data')->pluck('name')->all())->toBe(['Mexico', 'Spain']);
    app('auth')->forgetGuards();
    $mine = getJson('/api/v1/company/groups', actingInCompany($mia, $company))->assertOk();
    expect($mine->collect('data')->pluck('name')->all())->toBe(['Mexico'])
        ->and($mine->json('data.0.people.0.name'))->toBe('Mia')
        ->and($mine->json('data.0.people.0'))->not->toHaveKey('email');
});

test('P3: joining a group already on projects tells the person once, with the count; leaving tells nobody', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $group = makeGroup($company, 'Mexico');
    groupOnProject(makeProject($company, ['title' => 'A']), $group);
    groupOnProject(makeProject($company, ['title' => 'B']), $group);
    $headers = actingInCompany($owner, $company);

    postJson("/api/v1/company/groups/{$group->id}/members", ['membershipId' => membershipOf($company, $mia)->id], $headers)->assertOk();
    $told = Notification::query()->where('user_id', $mia->id)->sole();
    expect($told->type)->toBe('added_to_group')
        ->and($told->data)->toBe(['group' => $group->id, 'projects' => 2]);

    deleteJson("/api/v1/company/groups/{$group->id}/members/{$mia->id}", [], $headers)->assertOk();
    expect(Notification::query()->where('user_id', $mia->id)->count())->toBe(1);
});

test('P3: a group added to a project tells each person it brings, once; not those already on it', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$leo]]);
    $group = makeGroup($company, 'Mexico', $mia, $leo, $owner);

    postJson("/api/v1/projects/{$project->id}/groups", ['groupId' => $group->id], actingInCompany($owner, $company))
        ->assertOk()->assertJsonPath('data.0.name', 'Mexico')->assertJsonPath('data.0.count', 3);

    expect(Notification::query()->where('type', 'added_to_project')->pluck('user_id')->all())->toBe([$mia->id]);
});

test('every change is in the company\'s activity, the group named', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = jsonString(postJson('/api/v1/company/groups', ['name' => 'Mexico'], $headers), 'data.0.id');
    postJson("/api/v1/company/groups/{$id}/members", ['membershipId' => membershipOf($company, memberOf($company))->id], $headers)->assertOk();
    patchJson("/api/v1/company/groups/{$id}", ['name' => 'México'], $headers)->assertOk();
    deleteJson("/api/v1/company/groups/{$id}", [], $headers)->assertOk();

    $rows = getJson('/api/v1/company/activity', $headers)->assertOk()->collect('data');
    expect($rows->pluck('event')->take(4)->all())->toBe(['group.removed', 'group.renamed', 'group.member_added', 'group.created'])
        ->and(data_get($rows->first(), 'subject.label'))->toBe('México');
    inCompany($company, fn () => expect(Group::query()->count())->toBe(0));
});
