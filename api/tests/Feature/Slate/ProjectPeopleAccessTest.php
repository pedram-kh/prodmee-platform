<?php

use App\Domain\Identity\Models\User;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Slate\Services\ProjectAccess;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| P2-02 half 1 (D2–D6): members and externals see the projects they are on; owners and admins see
| every project; externals read without notes, budget, origin or comments. Each refusal is
| "eligible in every way but one".
*/

/**
 * @param  array<string, string>  $headers
 * @return list<string>
 */
function listedTitles(array $headers): array
{
    /** @var list<string> */
    return getJson('/api/v1/projects', $headers)->assertOk()->collect('data')->pluck('title')->sort()->values()->all();
}

test('a member sees only the projects they are on; an owner and an admin see all', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $mine = makeProject($company, ['title' => 'Mine', 'people' => [$member]]);
    $other = makeProject($company, ['title' => 'Other']);

    expect(listedTitles(actingInCompany($member, $company)))->toBe(['Mine']);
    getJson("/api/v1/projects/{$mine->id}", actingInCompany($member, $company))->assertOk();
    getJson("/api/v1/projects/{$other->id}", actingInCompany($member, $company))->assertNotFound();
    patchJson("/api/v1/projects/{$other->id}", ['title' => 'X'], actingInCompany($member, $company))->assertNotFound();

    foreach (['owner', 'admin'] as $role) {
        app('auth')->forgetGuards();
        expect(listedTitles(actingInCompany(memberOf($company, $role), $company)))->toBe(['Mine', 'Other']);
    }
});

test('an external sees only the projects they are on, read-only (403 on every write)', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $on = makeProject($company, ['title' => 'Shared', 'people' => [$external]]);
    makeProject($company, ['title' => 'Not shared']);
    $headers = actingInCompany($external, $company);
    $comment = inCompany($company, fn () => ProjectComment::query()->create(['project_id' => $on->id, 'body' => 'internal']));

    expect(listedTitles($headers))->toBe(['Shared']);
    getJson("/api/v1/projects/{$on->id}", $headers)->assertOk()
        ->assertJsonPath('data.audience', 'external')
        ->assertJsonPath('data.can', ['update' => false, 'comment' => false, 'managePeople' => false, 'managePartners' => false, 'managePartnerPeople' => false, 'leave' => false, 'archive' => false, 'restore' => false, 'manageDocuments' => false, 'removeCover' => false, 'autofill' => false, 'share' => false, 'seeBudget' => false, 'editBudget' => false, 'seeShortlist' => false, 'editShortlist' => false, 'editPrepro' => false, 'seeMedia' => false, 'manageDistribution' => false]);

    patchJson("/api/v1/projects/{$on->id}", ['title' => 'X'], $headers)->assertForbidden();
    postJson("/api/v1/projects/{$on->id}/stage", ['from' => 'idea', 'to' => 'development'], $headers)->assertForbidden();
    putJson("/api/v1/projects/{$on->id}/checklist/dev_deck", ['done' => true], $headers)->assertForbidden();
    postJson("/api/v1/projects/{$on->id}/comments", ['body' => 'hi'], $headers)->assertForbidden();
    deleteJson("/api/v1/projects/{$on->id}/comments/{$comment->id}", [], $headers)->assertForbidden();
    postJson("/api/v1/projects/{$on->id}/links", ['url' => 'https://example.com'], $headers)->assertForbidden();
    postJson("/api/v1/projects/{$on->id}/archive", [], $headers)->assertForbidden();
    postJson('/api/v1/projects', ['title' => 'X', 'format' => ['code' => 'film']], $headers)->assertForbidden();

    expect(getJson("/api/v1/projects/{$on->id}", $headers)->json('data.title'))->toBe('Shared');
});

test('an external never receives notes, budget tier, origin, comments or emails', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['email' => 'owner@example.test']);
    $external = memberOf($company, 'external', ['email' => 'guest@example.test']);
    $project = makeProject($company, ['title' => 'Shared', 'notes' => 'Secret note', 'budget_tier' => '5_10m', 'origin' => 'external', 'created_by' => $owner->id, 'people' => [$external]]);
    inCompany($company, fn () => ProjectComment::query()->create(['project_id' => $project->id, 'author_id' => $owner->id, 'body' => 'internal']));
    $headers = actingInCompany($external, $company);

    $list = getJson('/api/v1/projects', $headers)->assertOk();
    $page = getJson("/api/v1/projects/{$project->id}", $headers)->assertOk();
    $body = (string) $list->getContent().$page->getContent();

    expect($list->json('data.0.audience'))->toBe('external')->and($list->json('data.0.origin'))->toBeNull()->and($list->json('data.0.budgetTier'))->toBeNull()
        ->and($page->json('data.notes'))->toBeNull()->and($page->json('data.budgetTier'))->toBeNull()
        ->and($page->json('data.origin'))->toBeNull()->and($page->json('data.commentCount'))->toBe(0)
        ->and($page->json('data.createdBy.name'))->toBeString()
        ->and($body)->not->toContain('@example.test')
        ->and($body)->not->toContain('Secret note');
    getJson("/api/v1/projects/{$project->id}/comments", $headers)->assertNotFound();

    // Eligible in every way but the role: a member on the same project gets them all.
    app('auth')->forgetGuards();
    $member = memberOf($company);
    onProject($project, $member);
    $internal = actingInCompany($member, $company);
    getJson("/api/v1/projects/{$project->id}", $internal)->assertOk()
        ->assertJsonPath('data.audience', 'internal')->assertJsonPath('data.notes', 'Secret note')
        ->assertJsonPath('data.budgetTier', '5_10m')->assertJsonPath('data.commentCount', 1);
    getJson("/api/v1/projects/{$project->id}/comments", $internal)->assertOk()->assertJsonCount(1, 'data');
});

test('a person who leaves keeps their project rows, which give nothing; rejoining restores access (C6)', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['title' => 'Mine', 'people' => [$member]]);

    postJson('/api/v1/company/leave', [], actingInCompany($member, $company))->assertNoContent();
    app('auth')->forgetGuards();

    expect(inCompany($company, fn () => ProjectMember::query()->where('user_id', $member->id)->count()))->toBe(1);
    getJson("/api/v1/projects/{$project->id}", actingInCompany($member, $company))->assertForbidden()->assertJsonPath('error.code', 'company_access_denied');

    addMember($company, $member);
    app('auth')->forgetGuards();
    expect(listedTitles(actingInCompany($member, $company)))->toBe(['Mine']);
});

test('leave, invited again by email, accept with the new link: the same account rejoins and sees its project (walk DX1)', function () {
    Mail::fake();
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $member = memberOf($company, 'member', ['email' => 'rejoin@example.test']);
    $project = makeProject($company, ['title' => 'Mine', 'people' => [$member]]);

    postJson('/api/v1/company/leave', [], actingInCompany($member, $company))->assertNoContent();
    app('auth')->forgetGuards();

    postJson('/api/v1/company/invitations', ['email' => 'Rejoin@Example.test', 'name' => 'Back Again', 'role' => 'member'], actingInCompany($owner, $company))->assertCreated();
    app('auth')->forgetGuards();
    postJson('/api/v1/invitations/accept', ['token' => lastInvitationToken()], signedInHeaders($member))->assertOk();
    app('auth')->forgetGuards();

    expect(roleOf($company, $member))->toBe('member')
        ->and(listedTitles(actingInCompany($member, $company)))->toBe(['Mine']);
    getJson("/api/v1/projects/{$project->id}", actingInCompany($member, $company))->assertOk();
});

test('a disabled membership\'s rows give nothing; re-enabled, they give access again', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $member = memberOf($company);
    $project = makeProject($company, ['title' => 'Mine', 'people' => [$member]]);
    $membership = membershipOf($company, $member);

    postJson("/api/v1/company/members/{$membership->id}/disable", [], actingInCompany($owner, $company))->assertOk();
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$project->id}", actingInCompany($member, $company))->assertForbidden()->assertJsonPath('error.code', 'company_access_denied');

    app('auth')->forgetGuards();
    postJson("/api/v1/company/members/{$membership->id}/enable", [], actingInCompany($owner, $company))->assertOk();
    app('auth')->forgetGuards();
    expect(listedTitles(actingInCompany($member, $company)))->toBe(['Mine']);
});

test('same person, other company: their project rows in company A give nothing in company B', function () {
    $a = makeCompany();
    $b = makeCompany();
    $person = memberOf($a);
    addMember($b, $person);
    $projectOfA = makeProject($a, ['title' => 'In A', 'people' => [$person]]);
    makeProject($b, ['title' => 'In B']);
    $inB = actingInCompany($person, $b);

    expect(listedTitles($inB))->toBe([]);
    getJson("/api/v1/projects/{$projectOfA->id}", $inB)->assertNotFound();
    app('auth')->forgetGuards();
    expect(listedTitles(actingInCompany($person, $a)))->toBe(['In A']);
});

test('the policy asks about the project, not only the role (behind the binding, D2)', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $external = memberOf($company, 'external');
    $owner = memberOf($company, 'owner');
    $on = makeProject($company, ['people' => [$member, $external]]);
    $off = makeProject($company);
    $other = makeProject(makeCompany());
    $allows = fn (User $user, string $ability, Project $project) => asMemberOf($company, $user, fn () => Gate::forUser($user)->allows($ability, $project));

    foreach (['view', 'update', 'comment'] as $ability) {
        expect($allows($member, $ability, $on))->toBeTrue("member $ability on")
            ->and($allows($member, $ability, $off))->toBeFalse("member $ability off")
            ->and($allows($owner, $ability, $other))->toBeFalse("owner $ability other company");
    }
    expect($allows($external, 'view', $on))->toBeTrue()
        ->and($allows($external, 'update', $on))->toBeFalse()
        ->and($allows($external, 'comment', $on))->toBeFalse()
        ->and($allows($external, 'view', $off))->toBeFalse()
        ->and($allows($owner, 'managePeople', $off))->toBeTrue()
        ->and($allows($member, 'managePeople', $on))->toBeFalse()
        ->and($allows($owner, 'archive', $other))->toBeFalse();
});

test('the audience fails closed: only owner, admin and member are internal; any other or no role is the most restrictive (review R1)', function (?string $role, string $audience) {
    $current = new CurrentCompany;
    $company = makeCompany();
    if ($role === null) {
        $seen = $current->runAs($company->id, fn () => (new ProjectAccess($current))->audience());
    } else {
        $current->enterAsMember($company->id, (string) Str::uuid7(), $role, (string) Str::uuid7());
        $seen = (new ProjectAccess($current))->audience();
    }
    expect($seen)->toBe($audience);
})->with([
    'owner' => ['owner', ProjectAccess::INTERNAL],
    'admin' => ['admin', ProjectAccess::INTERNAL],
    'member' => ['member', ProjectAccess::INTERNAL],
    'external' => ['external', ProjectAccess::EXTERNAL],
    'an unknown role' => ['partner', ProjectAccess::EXTERNAL],
    'an empty role' => ['', ProjectAccess::EXTERNAL],
    'no role (a job or a stream outside the middleware)' => [null, ProjectAccess::EXTERNAL],
]);
