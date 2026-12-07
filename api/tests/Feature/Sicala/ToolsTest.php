<?php

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Sicala\Conversations\ToolExecutor;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRegistry;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Sicala\Tools\InviteMember;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\getJson;

/*
| P1-06 S2 (D3, C2, C6): four tools, each "eligible in every way but one". A tool is offered only in
| its door and when its policy allows; called anyway, it is refused; inputs pass the API's rules.
*/

/** @return list<string> */
function offeredTo(User $user, ?Company $company = null): array
{
    $context = toolContext($user, $company);
    $names = fn (): array => array_map(fn (Tool $t) => $t->name(), app(ToolRegistry::class)->offered($context));

    return $company === null ? $names() : asMemberOf($company, $user, $names);
}

/**
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function callTool(string $name, array $input, ToolContext $context, ?Company $company = null, ?User $user = null): array
{
    $call = function () use ($name, $input, $context): array {
        $executor = app(ToolExecutor::class);
        $check = $executor->check($name, $input, $context);
        if (! $check['ok']) {
            return $check;
        }

        return $executor->run($check['tool'], $check['arguments'], $context);
    };

    return $company === null || $user === null ? $call() : asMemberOf($company, $user, $call);
}

test('every tool: identity and companies are context, not tools (C6); each is offered in its door and by its policy', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $member = memberOf($company, 'member');
    $external = memberOf($company, 'external');

    // P2-01 (D8): the Slate's two read tools join the four of P1-06. P2-06 C-S2: eight project writes.
    // P2-06 C-S7: the sales and depth writes; open_page (read) for anyone who sees projects.
    $slateWrites = ['add_budget_line', 'add_buyer', 'add_distribution_contact', 'add_project_comment', 'add_project_link', 'add_talent_candidate', 'create_pitch', 'create_project', 'move_project_stage', 'place_file', 'set_checklist_item', 'set_project_cover', 'set_talent_status', 'update_pitch_status', 'update_project'];
    $people = ['add_project_people', 'remove_project_person'];
    // P3 Part B: the greenlight's two reads and fourteen proposals, for owners, admins and members.
    $greenlight = ['add_greenlight_note', 'cast_greenlight_vote', 'close_greenlight_vote', 'get_greenlight', 'list_greenlights', 'mark_greenlight_needs_development', 'name_greenlight_approver', 'reconsider_greenlight', 'reopen_greenlight', 'score_greenlight_quadrant', 'send_greenlight_to_committee', 'set_greenlight_checklist_item', 'set_greenlight_intake', 'set_greenlight_manager', 'start_greenlight', 'submit_greenlight'];
    // CH-010 T8: the tasks (a read and three proposals) for owners, admins and members, never an external.
    $tasks = ['complete_task', 'create_task', 'delete_task', 'search_tasks'];
    // CH-010 T8 part B: the calendar (a read and a proposal), the same people.
    $tasks = [...$tasks, 'create_event', 'list_events'];
    // P4 run 3 (P12, Q6): the producer's four content tools in the company door (owners and admins
    // all four; a member all but make_offer; never an external), and the writer's five, offered only
    // in the Content door (SicalaContentToolsTest), so never here.
    $producer = ['content_open_story', 'content_request_access', 'content_search_stories'];
    $writer = ['content_my_offers', 'content_my_stories', 'content_open', 'content_propose_story_edit', 'content_propose_visibility'];
    $companyTools = ['get_my_profile', 'get_project', 'invite_member', 'list_team_members', 'open_page', 'search_projects', 'update_my_profile', ...$slateWrites, ...$people, ...$greenlight, ...$tasks, ...$producer, 'content_make_offer'];
    sort($companyTools);
    $all = [...$companyTools, ...$writer];
    sort($all);
    $offered = function (array $names): array {
        sort($names);

        return $names;
    };
    expect(array_map(fn (Tool $t) => $t->name(), app(ToolRegistry::class)->all()))->toBe($all);

    expect(offeredTo($owner, $company))->toBe($companyTools)
        ->and(offeredTo($admin, $company))->toBe($companyTools)
        // A member may not invite, nor manage a project's people (D4), nor make an offer (P7, P12).
        ->and(offeredTo($member, $company))->toBe($offered(['get_my_profile', 'get_project', 'list_team_members', 'open_page', 'search_projects', 'update_my_profile', ...$slateWrites, ...$greenlight, ...$tasks, ...$producer]))
        // An external may not see the team (the member-list rule) and is offered no write (D-C1).
        ->and(offeredTo($external, $company))->toBe(['get_my_profile', 'get_project', 'open_page', 'search_projects', 'update_my_profile'])
        // No company, so no company tools.
        ->and(offeredTo($owner))->toBe(['get_my_profile', 'update_my_profile']);
});

// Pedram's walk (P1-06): every turn failed with a 400 because the tools were sent `strict` with
// length and range limits in their schemas. The scripted model accepts anything, so the rule is
// checked here, on every definition any person can be offered.
test('no tool is sent in strict mode with a schema strict mode rejects (a 400 from the API)', function () {
    $company = makeCompany();
    $problems = [];
    foreach ([[memberOf($company, 'owner'), $company], [memberOf($company, 'admin'), $company], [memberOf($company, 'member'), $company], [User::factory()->create(), null]] as [$user, $in]) {
        foreach (app(ToolRegistry::class)->definitions(toolContext($user, $in)) as $definition) {
            if (($definition['strict'] ?? false) === true) {
                foreach (strictSchemaRejects($definition['input_schema']) as $keyword) {
                    $problems[] = (is_string($definition['name']) ? $definition['name'] : '?').": {$keyword}";
                }
            }
        }
    }

    expect($problems)->toBe([]);
});

test('get_my_profile returns what GET /me/profile returns, without photo URLs', function () {
    $user = User::factory()->create(['name' => 'Ana García']);
    getJson('/api/v1/me/profile', signedInHeaders($user))->assertOk();
    $out = callTool('get_my_profile', [], toolContext($user));
    $doc = app(Profiles::class)->document($user->id);

    expect($out['ok'])->toBeTrue()
        ->and(data_get($out, 'result.profile.displayName'))->toBe($doc?->displayName)
        ->and(data_get($out, 'result.profile'))->not->toHaveKey('photo');
});

test('list_team_members follows the member-list rule, searches and pages', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga Owner', 'email' => 'olga@example.test']);
    memberOf($company, 'member', ['name' => 'Lucía Pérez', 'email' => 'lucia@example.test']);
    memberOf($company, 'admin', ['name' => 'Marta Gil', 'email' => 'marta@example.test']);
    $external = memberOf($company, 'external', ['name' => 'Eve Outside', 'email' => 'eve@example.test']);
    $other = makeCompany();
    memberOf($other, 'owner', ['name' => 'Other Person', 'email' => 'other@example.test']);

    $all = callTool('list_team_members', [], toolContext($owner, $company), $company, $owner);
    expect($all['ok'])->toBeTrue()
        ->and(array_column((array) data_get($all, 'result.members'), 'email'))->toBe(['olga@example.test', 'lucia@example.test', 'marta@example.test', 'eve@example.test'])
        ->and(data_get($all, 'result.total'))->toBe(4);

    // Search by part of a name or email.
    $search = callTool('list_team_members', ['query' => 'LUC'], toolContext($owner, $company), $company, $owner);
    expect(array_column((array) data_get($search, 'result.members'), 'name'))->toBe(['Lucía Pérez']);

    // Paged with a cursor.
    $page1 = callTool('list_team_members', ['limit' => 3], toolContext($owner, $company), $company, $owner);
    $page2 = callTool('list_team_members', ['limit' => 3, 'cursor' => data_get($page1, 'result.nextCursor')], toolContext($owner, $company), $company, $owner);
    expect(data_get($page1, 'result.nextCursor'))->toBe('3')
        ->and(array_column((array) data_get($page2, 'result.members'), 'email'))->toBe(['eve@example.test'])
        ->and(data_get($page2, 'result.nextCursor'))->toBeNull();

    // One thing different: an external calling it anyway is refused (not offered, and refused).
    $refused = callTool('list_team_members', [], toolContext($external, $company), $company, $external);
    expect($refused)->toBe(['ok' => false, 'reason' => 'policy', 'error' => 'tool_not_allowed']);

    // One thing different: a personal conversation has no team.
    expect(callTool('list_team_members', [], toolContext($owner))['reason'] ?? null)->toBe('policy');
});

test('invite_member can never invite an owner (C2); an admin invites members; a member is refused', function () {
    Mail::fake();
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $member = memberOf($company, 'member');
    $input = ['email' => 'New.Person@Example.test', 'name' => 'New Person', 'role' => 'member'];

    // Eligible: an admin invites a member, through the Team page's own action.
    $done = callTool('invite_member', $input, toolContext($admin, $company), $company, $admin);
    expect($done['ok'])->toBeTrue()
        ->and(inCompany($company, fn () => Invitation::query()->where('email', 'new.person@example.test')->first()?->role->value))->toBe('member');

    // One thing different: the owner role, even asked by the owner: refused by the rules (C2).
    $owned = callTool('invite_member', [...$input, 'email' => 'boss@example.test', 'role' => 'owner'], toolContext($owner, $company), $company, $owner);
    expect($owned)->toMatchArray(['ok' => false, 'reason' => 'invalid'])
        ->and(inCompany($company, fn () => Invitation::query()->where('email', 'boss@example.test')->exists()))->toBeFalse();

    // And refused by the tool itself if it ever got there (defence in depth).
    expect(fn () => asMemberOf($company, $owner, fn () => app(InviteMember::class)->run([...$input, 'role' => 'owner'], toolContext($owner, $company))))
        ->toThrow(ToolFailed::class, 'sicala.tool.role_not_allowed');

    // One thing different: a member may not invite at all.
    expect(callTool('invite_member', [...$input, 'email' => 'x@example.test'], toolContext($member, $company), $company, $member))
        ->toBe(['ok' => false, 'reason' => 'policy', 'error' => 'tool_not_allowed']);

    // One thing different: the same email again is the Team page's own refusal, as a code.
    expect(callTool('invite_member', $input, toolContext($admin, $company), $company, $admin))
        ->toBe(['ok' => false, 'reason' => 'error', 'error' => 'invitation_pending']);

    // The schema offered to the model has no owner role either.
    expect(data_get(app(InviteMember::class)->schema(), 'properties.role.enum'))->toBe(['admin', 'member', 'external']);
});

test('update_my_profile merges fields, validates with the profile page\'s own rules, and refuses an http link', function () {
    $user = User::factory()->create(['name' => 'Ana García']);
    getJson('/api/v1/me/profile', signedInHeaders($user))->assertOk();

    $ok = callTool('update_my_profile', ['headline' => 'Producer and writer', 'skills' => ['Budgeting']], toolContext($user));
    $doc = app(Profiles::class)->document($user->id);
    expect($ok['ok'])->toBeTrue()
        ->and($doc?->headline)->toBe('Producer and writer')
        ->and($doc?->skills)->toBe(['Budgeting'])
        // Fields not given stay as they were.
        ->and($doc?->displayName)->toBe('Ana García');

    // One thing different: an http link is refused by the profile request's own rule.
    $bad = callTool('update_my_profile', ['links' => ['imdb' => 'http://imdb.com/name/x']], toolContext($user));
    expect($bad)->toMatchArray(['ok' => false, 'reason' => 'invalid'])
        ->and(app(Profiles::class)->document($user->id)?->links['imdb'])->toBeNull();

    // One thing different: a key the tool does not take is dropped, not saved.
    callTool('update_my_profile', ['headline' => 'Again', 'visibility' => 'public'], toolContext($user));
    expect(app(Profiles::class)->document($user->id)?->visibility)->toBe('private');
});

test('list_team_members marks a member whose account Prodmee disabled, as the Team page does (P2-01 walk F8)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['email' => 'olga@example.test']);
    $locked = memberOf($company, 'member', ['email' => 'locked@example.test']);
    $locked->forceFill(['status' => 'disabled'])->save();

    $all = callTool('list_team_members', [], toolContext($owner, $company), $company, $owner);
    $rows = collect((array) data_get($all, 'result.members'));
    $row = fn (string $email) => (array) $rows->firstWhere('email', $email);

    expect($row('locked@example.test')['accountDisabled'] ?? null)->toBeTrue()
        ->and($row('locked@example.test')['status'] ?? null)->toBe('active')
        ->and($row('olga@example.test')['accountDisabled'] ?? null)->toBeFalse();
});
