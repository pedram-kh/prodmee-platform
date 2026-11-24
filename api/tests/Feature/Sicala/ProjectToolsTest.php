<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Sicala\Conversations\ToolExecutor;
use App\Domain\Sicala\Services\CardOrder;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Slate\Sicala\Tools\AddProjectPeopleTool;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;

/*
| P2-06 C-S2 (D-C1, DC-3 = A, QC4 = A, QC5 = A, C6, D-C2): Sícala's project writes. Each tool is the
| route: its rules, its policy before the card and again at confirm, its action and activity, and
| setter S7 for a partner with edit (never origin, notes or people). The card is exact.
*/

/**
 * What the person would see for a call: the card, or the refusal.
 *
 * @param  array<string, mixed>  $input
 * @return array{ok: bool, summary: array<string, string>, error: string}
 */
function cardFor(User $user, Company $company, string $tool, array $input): array
{
    return asMemberOf($company, $user, function () use ($user, $company, $tool, $input): array {
        $context = toolContext($user, $company);
        $check = app(ToolExecutor::class)->check($tool, $input, $context);

        return $check['ok']
            ? ['ok' => true, 'summary' => $check['tool']->summary($check['arguments'], $context), 'error' => '']
            : ['ok' => false, 'summary' => [], 'error' => $check['error']];
    });
}

/**
 * Confirm a call as the confirm route does: checked again, then run.
 *
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function confirmTool(User $user, Company $company, string $tool, array $input): array
{
    return asMemberOf($company, $user, function () use ($user, $company, $tool, $input): array {
        $context = toolContext($user, $company);
        $executor = app(ToolExecutor::class);
        $check = $executor->check($tool, $input, $context);

        return $check['ok'] ? $executor->run($check['tool'], $check['arguments'], $context) : $check;
    });
}

/** @return list<string> */
function eventsIn(Company $company): array
{
    /** @var list<string> */
    return inCompany($company, fn () => CompanyActivity::query()->where('event', 'like', 'project.%')->orderBy('created_at')->orderBy('id')->pluck('event')->all());
}

function membershipIdOf(Company $company, User $user): string
{
    $id = inCompany($company, fn () => Membership::query()->where('user_id', $user->id)->value('id'));

    return is_string($id) ? $id : '';
}

test('update_project: several fields in one card, each old → new; one confirm writes them all, as the route', function () {
    $acme = makeCompany(['name' => 'Acme']);
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'format' => 'series', 'people' => [$ana]]);
    $input = ['projectId' => $project->id, 'logline' => 'A keeper stays on.', 'format' => ['code' => 'film'], 'budgetTier' => '1_3m'];

    expect(cardFor($ana, $acme, 'update_project', $input))->toBe(['ok' => true, 'summary' => [
        'project' => 'Faro',
        // In the order of the project page's fields.
        'format' => 'Series → Film',
        'budgetTier' => '— → $1–3M',
        'logline' => '— → A keeper stays on.',
    ], 'error' => '']);
    expect(confirmTool($ana, $acme, 'update_project', $input))->toMatchArray(['ok' => true]);
    $row = inCompany($acme, fn () => Project::query()->findOrFail($project->id));
    expect([$row->logline, $row->format, $row->budget_tier])->toBe(['A keeper stays on.', 'film', '1_3m'])
        ->and(eventsIn($acme))->toBe(['project.updated']);
});

test('update_project: the route\'s rules (no stage, lengths, one choice) and no card without a field', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$ana]]);

    expect(cardFor($ana, $acme, 'update_project', ['projectId' => $project->id, 'stage' => 'delivered'])['error'])->toBe('invalid_input:stage')
        ->and(cardFor($ana, $acme, 'update_project', ['projectId' => $project->id, 'logline' => str_repeat('x', 601)])['error'])->toBe('invalid_input:logline')
        ->and(cardFor($ana, $acme, 'update_project', ['projectId' => $project->id])['error'])->toBe('invalid_input:no_fields')
        ->and(cardFor($ana, $acme, 'update_project', ['projectId' => $project->id, 'format' => ['code' => 'film', 'optionId' => '01a1f838-1b9c-7317-89ea-5f0d98458202']])['error'])->toBe('invalid_input:format');
});

test('no card when the policy refuses: a member not on the project, another company\'s project; an archived one says so', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $member = memberOf($acme, 'member');
    $elsewhere = makeProject(makeCompany(), ['title' => 'Not yours']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$owner]]);
    $archived = makeProject($acme, ['title' => 'Old', 'people' => [$owner]]);
    inCompany($acme, fn () => Project::query()->findOrFail($archived->id)->delete());

    expect(cardFor($member, $acme, 'update_project', ['projectId' => $project->id, 'title' => 'X'])['error'])->toBe('not_found')
        ->and(cardFor($owner, $acme, 'update_project', ['projectId' => $elsewhere->id, 'title' => 'X'])['error'])->toBe('not_found')
        ->and(cardFor($owner, $acme, 'add_project_comment', ['projectId' => $archived->id, 'body' => 'Hi'])['error'])->toBe('project_archived');
});

test('an external is offered no write tool, and a call is refused before a card', function () {
    $acme = makeCompany();
    $ext = memberOf($acme, 'external');
    $project = makeProject($acme, ['people' => [$ext]]);

    foreach (['update_project' => ['projectId' => $project->id, 'title' => 'X'], 'add_project_comment' => ['projectId' => $project->id, 'body' => 'Hi'], 'set_checklist_item' => ['projectId' => $project->id, 'itemKey' => 'dev_script', 'done' => true]] as $tool => $input) {
        expect(cardFor($ext, $acme, $tool, $input)['error'])->toBe('tool_not_allowed');
    }
});

test('refused at confirm when access ended between the card and the confirm: nothing is written', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $ana = memberOf($acme, 'member');
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$owner, $ana]]);
    expect(cardFor($ana, $acme, 'update_project', ['projectId' => $project->id, 'title' => 'Faro II'])['ok'])->toBeTrue();

    inCompany($acme, fn () => ProjectMember::query()->where('project_id', $project->id)->where('user_id', $ana->id)->delete());

    expect(confirmTool($ana, $acme, 'update_project', ['projectId' => $project->id, 'title' => 'Faro II']))->toBe(['ok' => false, 'reason' => 'policy', 'error' => 'not_found'])
        ->and(inCompany($acme, fn () => Project::query()->findOrFail($project->id)->title))->toBe('Faro');
});

test('create_project: the route\'s rules and the create policy; the card lists the fields; the creator is on it', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'es']);
    $input = ['title' => 'Costa Norte', 'format' => ['code' => 'series'], 'logline' => 'Dos hermanas.'];

    expect(cardFor($ana, $acme, 'create_project', $input))->toBe(['ok' => true, 'summary' => ['title' => 'Costa Norte', 'format' => 'Serie', 'logline' => 'Dos hermanas.', 'stage' => 'Idea'], 'error' => ''])
        ->and(cardFor($ana, $acme, 'create_project', ['title' => 'No format'])['error'])->toBe('invalid_input:format');
    $result = confirmTool($ana, $acme, 'create_project', $input);
    $id = data_get($result, 'result.projectId');
    expect(inCompany($acme, fn () => [Project::query()->whereKey($id)->value('stage'), ProjectMember::query()->where('project_id', $id)->pluck('user_id')->all()]))->toBe(['idea', [$ana->id]])
        ->and(eventsIn($acme))->toBe(['project.created']);
});

test('move_project_stage: old → new stage; no card when `from` is not where it is; stage_conflict at confirm', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'stage' => 'idea', 'people' => [$ana]]);

    expect(cardFor($ana, $acme, 'move_project_stage', ['projectId' => $project->id, 'from' => 'idea', 'to' => 'development']))->toBe(['ok' => true, 'summary' => ['project' => 'Faro', 'stage' => 'Idea → Development'], 'error' => ''])
        ->and(cardFor($ana, $acme, 'move_project_stage', ['projectId' => $project->id, 'from' => 'packaging', 'to' => 'development'])['error'])->toBe('stage_conflict')
        ->and(cardFor($ana, $acme, 'move_project_stage', ['projectId' => $project->id, 'from' => 'idea', 'to' => 'idea'])['error'])->toBe('invalid_input:to');

    // Someone moved it after the card: the confirm changes nothing.
    inCompany($acme, fn () => Project::query()->whereKey($project->id)->update(['stage' => 'financing']));
    expect(confirmTool($ana, $acme, 'move_project_stage', ['projectId' => $project->id, 'from' => 'idea', 'to' => 'development'])['error'])->toBe('stage_conflict');
    expect(confirmTool($ana, $acme, 'move_project_stage', ['projectId' => $project->id, 'from' => 'financing', 'to' => 'production']))->toMatchArray(['ok' => true])
        ->and(inCompany($acme, fn () => Project::query()->findOrFail($project->id)->stage))->toBe('production');
});

test('set_checklist_item, add_project_comment, add_project_link: exact cards, the route\'s action and activity', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);

    expect(cardFor($ana, $acme, 'set_checklist_item', ['projectId' => $project->id, 'itemKey' => 'dev_script', 'done' => true])['summary'])->toMatchArray(['project' => 'Faro', 'done' => 'Pending → Done'])
        ->and(cardFor($ana, $acme, 'set_checklist_item', ['projectId' => $project->id, 'itemKey' => 'not_an_item', 'done' => true])['error'])->toBe('invalid_input:itemKey')
        ->and(cardFor($ana, $acme, 'add_project_comment', ['projectId' => $project->id, 'body' => 'Call the agent.'])['summary'])->toBe(['project' => 'Faro', 'comment' => 'Call the agent.'])
        ->and(cardFor($ana, $acme, 'add_project_link', ['projectId' => $project->id, 'url' => 'vimeo.com/123', 'label' => 'Teaser'])['summary'])->toBe(['project' => 'Faro', 'url' => 'https://vimeo.com/123', 'label' => 'Teaser'])
        ->and(cardFor($ana, $acme, 'add_project_link', ['projectId' => $project->id, 'url' => 'javascript:alert(1)'])['error'])->toBe('invalid_input:url');

    confirmTool($ana, $acme, 'set_checklist_item', ['projectId' => $project->id, 'itemKey' => 'dev_script', 'done' => true]);
    confirmTool($ana, $acme, 'add_project_comment', ['projectId' => $project->id, 'body' => 'Call the agent.']);
    confirmTool($ana, $acme, 'add_project_link', ['projectId' => $project->id, 'url' => 'vimeo.com/123', 'label' => 'Teaser']);

    expect(inCompany($acme, fn () => [
        ProjectChecklistItem::query()->where('project_id', $project->id)->where('item_key', 'dev_script')->value('done'),
        ProjectComment::query()->where('project_id', $project->id)->value('author_id'),
        ProjectLink::query()->where('project_id', $project->id)->value('url'),
    ]))->toBe([true, $ana->id, 'https://vimeo.com/123'])
        // A comment records no activity row (as the route: only a deletion does).
        ->and(eventsIn($acme))->toBe(['project.checklist_changed', 'project.link_added']);
});

test('add_project_people: one card names the person and every project; all or nothing; owners and admins only', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner', ['locale' => 'en']);
    $member = memberOf($acme, 'member');
    $lucia = memberOf($acme, 'member', ['name' => 'Lucía Pérez']);
    $faro = makeProject($acme, ['title' => 'Faro', 'people' => [$owner]]);
    $costa = makeProject($acme, ['title' => 'Costa Norte', 'people' => [$owner]]);
    $memberId = membershipIdOf($acme, $lucia);

    expect(cardFor($owner, $acme, 'add_project_people', ['memberId' => $memberId, 'projectIds' => [$faro->id, $costa->id]]))
        ->toBe(['ok' => true, 'summary' => ['person' => 'Lucía Pérez (Member)', 'projects' => 'Faro, Costa Norte'], 'error' => ''])
        ->and(cardFor($member, $acme, 'add_project_people', ['memberId' => $memberId, 'projectIds' => [$faro->id]])['error'])->toBe('tool_not_allowed');

    // Already on one of them: no card at all.
    onProject($costa, $lucia);
    expect(cardFor($owner, $acme, 'add_project_people', ['memberId' => $memberId, 'projectIds' => [$faro->id, $costa->id]])['error'])->toBe('person_already_on');
    // And if that happens between the card and the confirm, neither project changes.
    $outcome = asMemberOf($acme, $owner, function () use ($owner, $acme, $memberId, $faro, $costa) {
        $tool = app(AddProjectPeopleTool::class);

        return app(ToolExecutor::class)->run($tool, ['memberId' => $memberId, 'projectIds' => [$faro->id, $costa->id]], toolContext($owner, $acme));
    });
    expect($outcome['ok'])->toBeFalse()
        ->and(inCompany($acme, fn () => ProjectMember::query()->where('project_id', $faro->id)->where('user_id', $lucia->id)->exists()))->toBeFalse();

    inCompany($acme, fn () => ProjectMember::query()->where('project_id', $costa->id)->where('user_id', $lucia->id)->delete());
    expect(confirmTool($owner, $acme, 'add_project_people', ['memberId' => $memberId, 'projectIds' => [$faro->id, $costa->id]]))->toMatchArray(['ok' => true])
        ->and(inCompany($acme, fn () => ProjectMember::query()->where('user_id', $lucia->id)->count()))->toBe(2);
});

test('remove_project_person: the only removal; names the person and the project; owners and admins only', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'admin');
    $lucia = memberOf($acme, 'member', ['name' => 'Lucía Pérez']);
    $faro = makeProject($acme, ['title' => 'Faro', 'people' => [$owner, $lucia]]);
    $memberId = membershipIdOf($acme, $lucia);

    expect(cardFor($owner, $acme, 'remove_project_person', ['projectId' => $faro->id, 'memberId' => $memberId]))->toBe(['ok' => true, 'summary' => ['person' => 'Lucía Pérez', 'project' => 'Faro'], 'error' => '']);
    confirmTool($owner, $acme, 'remove_project_person', ['projectId' => $faro->id, 'memberId' => $memberId]);
    expect(inCompany($acme, fn () => ProjectMember::query()->where('project_id', $faro->id)->pluck('user_id')->all()))->toBe([$owner->id])
        ->and(cardFor($owner, $acme, 'remove_project_person', ['projectId' => $faro->id, 'memberId' => $memberId])['error'])->toBe('person_not_on_project');
});

test('a partner with edit writes through S7, recorded in the owner\'s log; never origin, notes or people', function () {
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany(['name' => 'Beta Studio']);
    $ana = memberOf($acme, 'owner');
    $bea = memberOf($beta, 'owner', ['locale' => 'en']);
    $lucia = memberOf($beta, 'member');
    $project = makeProject($acme, ['title' => 'The Border', 'stage' => 'packaging', 'notes' => 'Secret', 'people' => [$ana]]);
    makePartnership($project, $beta, 'edit');

    expect(cardFor($bea, $beta, 'update_project', ['projectId' => $project->id, 'title' => 'La frontera'])['summary'])->toBe(['project' => 'The Border', 'title' => 'The Border → La frontera'])
        ->and(cardFor($bea, $beta, 'update_project', ['projectId' => $project->id, 'notes' => 'Mine'])['error'])->toBe('forbidden_field')
        ->and(cardFor($bea, $beta, 'update_project', ['projectId' => $project->id, 'origin' => 'internal'])['error'])->toBe('forbidden_field')
        ->and(cardFor($bea, $beta, 'add_project_people', ['memberId' => membershipIdOf($beta, $lucia), 'projectIds' => [$project->id]])['error'])->toBe('forbidden');

    expect(confirmTool($bea, $beta, 'update_project', ['projectId' => $project->id, 'title' => 'La frontera']))->toMatchArray(['ok' => true]);
    expect(confirmTool($bea, $beta, 'move_project_stage', ['projectId' => $project->id, 'from' => 'packaging', 'to' => 'financing']))->toMatchArray(['ok' => true]);
    $row = inCompany($acme, fn () => Project::query()->findOrFail($project->id));
    expect([$row->title, $row->stage, $row->notes])->toBe(['La frontera', 'financing', 'Secret']);
    $log = inCompany($acme, fn () => CompanyActivity::query()->where('event', 'like', 'project.%')->orderBy('created_at')->orderBy('id')->get()->map(fn ($r) => [$r->event, $r->actor_id, data_get($r->properties, 'as_company_id')])->all());
    expect($log)->toBe([['project.updated', $bea->id, $beta->id], ['project.stage_changed', $bea->id, $beta->id]]);
});

test('a read partner gets no card for any project write', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme, ['title' => 'The Border']);
    makePartnership($project, $beta, 'read');

    foreach (['update_project' => ['projectId' => $project->id, 'title' => 'X'], 'move_project_stage' => ['projectId' => $project->id, 'from' => 'idea', 'to' => 'development'], 'add_project_comment' => ['projectId' => $project->id, 'body' => 'Hi'], 'add_project_link' => ['projectId' => $project->id, 'url' => 'https://x.test']] as $tool => $input) {
        expect(cardFor($bea, $beta, $tool, $input)['error'])->toBe('forbidden');
    }
});

test('F2 (walk 1): the project first, then the fields in the fixed order, on the live card and on the stored card read back', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);
    $h = actingInCompany($ana, $acme);
    $id = sicalaConversation($h, '/api/v1/company/sicala');
    sicalaReady()->queue(['blocks' => [['tool' => 'update_project', 'input' => ['projectId' => $project->id, 'language' => 'Spanish', 'logline' => 'A keeper stays.', 'tagline' => 'The light stays on.']]]]);

    $stream = Pest\Laravel\postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Fill in the logline, tagline and language'], $h)->assertOk();
    $order = ['project', 'tagline', 'logline', 'language'];
    expect(array_keys((array) (sseEvent($stream, 'tool.proposal')['summary'] ?? [])))->toBe($order);

    app('auth')->forgetGuards();
    $runs = [];
    foreach ((array) Pest\Laravel\getJson("/api/v1/company/sicala/conversations/{$id}", $h)->assertOk()->json('data.items') as $item) {
        array_push($runs, ...(array) data_get($item, 'toolRuns', []));
    }
    // Postgres keeps no key order in jsonb: stored, the card comes back logline, project, tagline.
    expect(array_keys((array) data_get($runs[0] ?? [], 'summary')))->toBe($order);
});

test('F2: every card label the web knows has its place in the card order', function () {
    $en = json_decode((string) file_get_contents(base_path('../web/src/i18n/en.json')), true);
    $labels = array_keys((array) data_get($en, 'sicala.fields'));
    expect(array_values(array_diff($labels, CardOrder::KEYS)))->toBe([])
        ->and(CardOrder::sort(['logline' => 'a', 'project' => 'b', 'zeta' => 'z', 'tagline' => 'c', 'document' => 'd']))
        ->toBe(['project' => 'b', 'document' => 'd', 'tagline' => 'c', 'logline' => 'a', 'zeta' => 'z']);
});
