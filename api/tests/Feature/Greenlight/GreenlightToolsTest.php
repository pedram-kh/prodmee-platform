<?php

use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Sicala\Conversations\ToolExecutor;
use App\Domain\Tenancy\Models\Company;

/*
| Sícala's greenlight tools (P3 Part B): each is the route: its rules, the route's rule before the card
| and again at confirm (GreenlightAccess, Pools), its action, its activity. A vote, a close, a reopen
| and a reconsider are always a card the person confirms. Recorded replies are not needed here: the
| tools are called as the model would call them (ToolExecutor), as ProjectToolsTest does.
*/

/**
 * @param  array<string, mixed>  $input
 * @return array{ok: bool, summary: array<string, string>, error: string}
 */
function glCard(User $user, Company $company, string $tool, array $input): array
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
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function glConfirm(User $user, Company $company, string $tool, array $input): array
{
    return asMemberOf($company, $user, function () use ($user, $company, $tool, $input): array {
        $context = toolContext($user, $company);
        $executor = app(ToolExecutor::class);
        $check = $executor->check($tool, $input, $context);

        return $check['ok'] ? $executor->run($check['tool'], $check['arguments'], $context) : $check;
    });
}

test('get_greenlight reads the pipeline with labels; a pipeline-only viewer gets only the allowlisted project fields (C1)', function () {
    $company = makeCompany();
    $c = memberOf($company, 'member', ['name' => 'Cid']);
    seat($company, $c);
    $project = makeProject($company, ['title' => 'Tidewater', 'notes' => 'Secret notes']);
    pipelineAt($project, 'committee', votes: [[$c, 'yes']], intake: completeIntake());

    /** @var array<string, mixed> $result */
    $result = glConfirm($c, $company, 'get_greenlight', ['projectId' => $project->id])['result'];
    expect($result['stageLabel'] ?? null)->toBe('Greenlight committee')
        ->and($result['statusLabel'] ?? null)->toBe('In progress')
        ->and($result['committee'] ?? null)->toBe(['Cid'])
        ->and($result['youMay'] ?? null)->toMatchArray(['vote' => true, 'run' => false])
        ->and(json_encode($result))->not->toContain('Secret notes')
        ->and(glCard(memberOf($company), $company, 'get_greenlight', ['projectId' => $project->id])['error'])->toBe('not_found');
});

test('list_greenlights lists what the person may view, waiting for their vote first', function () {
    $company = makeCompany();
    $a = memberOf($company);
    $one = makeProject($company, ['title' => 'One', 'people' => [$a]]);
    $two = makeProject($company, ['title' => 'Two']);
    pipelineAt($one, 'ready');
    pipelineAt($two, 'initial', approvers: ['initial' => [$a]]);
    makeProject($company, ['title' => 'Hidden']);

    /** @var array{greenlights: list<array<string, mixed>>} $result */
    $result = glConfirm($a, $company, 'list_greenlights', [])['result'];
    expect(array_column((array) $result['greenlights'], 'title'))->toBe(['Two', 'One'])
        ->and(array_column((array) $result['greenlights'], 'waitingForYourVote'))->toBe([true, false]);
});

test('cast_greenlight_vote: a card naming the stage, round and vote; only for the pool, at the open stage and round', function () {
    $company = makeCompany();
    [$a, $b] = [memberOf($company), memberOf($company)];
    $other = memberOf($company);
    $project = makeProject($company, ['title' => 'Tidewater']);
    $gl = pipelineAt($project, 'initial', approvers: ['initial' => [$a, $b], 'gutcheck' => [$a]]);

    expect(glCard($a, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'initial', 'round' => 1, 'value' => 'yes']))
        ->toBe(['ok' => true, 'summary' => ['project' => 'Tidewater', 'stage' => 'Initial review', 'round' => '1', 'vote' => 'Yes'], 'error' => ''])
        // Not on the project and in no pool: the pipeline is not even visible.
        ->and(glCard($other, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'initial', 'round' => 1, 'value' => 'yes'])['error'])->toBe('not_found')
        ->and(glCard($a, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'initial', 'round' => 2, 'value' => 'yes'])['error'])->toBe('greenlight_vote_closed')
        ->and(glCard($a, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'gutcheck', 'round' => 1, 'value' => 'yes'])['error'])->toBe('greenlight_vote_closed');

    glConfirm($a, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'initial', 'round' => 1, 'value' => 'no']);
    glConfirm($b, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'initial', 'round' => 1, 'value' => 'yes']);
    expect(freshPipeline($gl)->stage)->toBe('gutcheck')
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'greenlight.voted')->count()))->toBe(2);
});

test('cast_greenlight_vote at Quadrant: refused until all four are scored (the prototype tool skipped the lock)', function () {
    $company = makeCompany();
    $c = memberOf($company);
    seat($company, $c, memberOf($company));
    $project = makeProject($company);
    pipelineAt($project, 'quadrant');

    expect(glConfirm($c, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'quadrant', 'round' => 1, 'value' => 'yes']))
        ->toMatchArray(['ok' => false, 'error' => 'greenlight_quadrants_unscored']);
});

test('a card is refused at confirm when access was lost in between (BR14)', function () {
    $company = makeCompany();
    $c = memberOf($company);
    $admin = memberOf($company, 'admin');
    seat($company, $c, $admin);
    $project = makeProject($company);
    pipelineAt($project, 'committee');

    expect(glCard($c, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1, 'value' => 'yes'])['ok'])->toBeTrue();
    inCompany($company, fn () => CommitteeMember::query()->where('user_id', $c->id)->delete());
    $result = glConfirm($c, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1, 'value' => 'yes']);
    expect($result['ok'] ?? null)->toBeFalse()
        ->and(in_array($result['error'] ?? null, ['not_found', 'forbidden'], true))->toBeTrue();
});

test('a vote proposed in round 1 and confirmed after a reopen is refused', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $c = memberOf($company);
    seat($company, $c);
    $project = makeProject($company);
    pipelineAt($project, 'committee', 'greenlit', votes: [[$c, 'yes']]);

    glConfirm($owner, $company, 'reopen_greenlight', ['projectId' => $project->id, 'round' => 1]);
    expect(glConfirm($c, $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1, 'value' => 'yes']))
        ->toMatchArray(['ok' => false, 'error' => 'greenlight_vote_closed']);
});

test('close, reopen and reconsider: managers only; the quorum rule holds for Sícala too', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $member = memberOf($company);
    $pool = array_map(fn () => memberOf($company), range(1, 3));
    seat($company, ...$pool);
    $project = makeProject($company, ['title' => 'Tidewater', 'people' => [$member]]);
    $gl = pipelineAt($project, 'committee', votes: [[$pool[0], 'yes']]);

    expect(glCard($member, $company, 'close_greenlight_vote', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1])['error'])->toBe('forbidden')
        ->and(glCard($admin, $company, 'close_greenlight_vote', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1]))
        ->toBe(['ok' => true, 'summary' => ['project' => 'Tidewater', 'stage' => 'Greenlight committee', 'round' => '1'], 'error' => ''])
        ->and(glConfirm($admin, $company, 'close_greenlight_vote', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1]))->toMatchArray(['ok' => false, 'error' => 'greenlight_quorum_missing']);

    glConfirm($pool[1], $company, 'cast_greenlight_vote', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1, 'value' => 'no']);
    glConfirm($admin, $company, 'close_greenlight_vote', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1]);
    expect(freshPipeline($gl)->status)->toBe('passed');

    expect(glCard($member, $company, 'reconsider_greenlight', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1])['error'])->toBe('forbidden');
    glConfirm($admin, $company, 'reconsider_greenlight', ['projectId' => $project->id, 'stage' => 'committee', 'round' => 1]);
    expect(freshPipeline($gl)->only(['status', 'round']))->toBe(['status' => 'open', 'round' => 2]);
});

test('the run tools: start, intake, approvers, submit, quadrants, check-list, send, needs development, manager, a note', function () {
    $company = makeCompany();
    $pia = memberOf($company, 'member', ['name' => 'Pia']);
    $ann = memberOf($company, 'member', ['name' => 'Ann']);
    $c = memberOf($company);
    seat($company, $c);
    $project = makeProject($company, ['title' => 'Tidewater', 'people' => [$pia]]);
    $call = fn (string $tool, array $input = []) => glConfirm($pia, $company, $tool, array_merge(['projectId' => $project->id], array_filter($input, fn ($k) => is_string($k), ARRAY_FILTER_USE_KEY)));

    expect(glCard($pia, $company, 'start_greenlight', ['projectId' => $project->id]))->toBe(['ok' => true, 'summary' => ['project' => 'Tidewater'], 'error' => '']);
    $call('start_greenlight');
    expect(glCard($pia, $company, 'start_greenlight', ['projectId' => $project->id])['error'])->toBe('greenlight_exists');

    expect(glCard($pia, $company, 'set_greenlight_intake', ['projectId' => $project->id, 'fields' => ['director' => 'Leo'], 'documentsProvided' => ['script']])['summary'])
        ->toBe(['project' => 'Tidewater', 'Director' => 'Leo', 'documentsProvided' => 'Script']);
    $call('set_greenlight_intake', ['fields' => completeIntake()]);
    expect(glCard($pia, $company, 'name_greenlight_approver', ['projectId' => $project->id, 'stage' => 'initial', 'userId' => $ann->id, 'action' => 'add'])['summary'])
        ->toBe(['project' => 'Tidewater', 'stage' => 'Initial review', 'approver' => 'Ann']);
    $call('name_greenlight_approver', ['stage' => 'initial', 'userId' => $ann->id, 'action' => 'add']);
    $call('name_greenlight_approver', ['stage' => 'gutcheck', 'userId' => $ann->id, 'action' => 'add']);
    $call('set_greenlight_manager', ['userId' => $pia->id]);
    $call('submit_greenlight');
    $gl = inCompany($company, fn () => Greenlight::query()->sole());
    expect($gl->stage)->toBe('initial')->and($gl->manager_id)->toBe($pia->id);

    $call('score_greenlight_quadrant', ['quadrant' => 'finance', 'score' => 'weak', 'note' => 'Thin']);
    $call('set_greenlight_checklist_item', ['itemNo' => 8, 'received' => 'yes', 'result' => 'flag', 'note' => 'Gap in 2019']);
    expect(glCard($pia, $company, 'set_greenlight_checklist_item', ['projectId' => $project->id, 'itemNo' => 8, 'received' => 'yes', 'result' => 'flag'])['summary'])
        ->toBe(['project' => 'Tidewater', 'item' => '8. Chain of title', 'received' => 'Yes', 'result' => 'Flagged'])
        ->and(glCard($pia, $company, 'send_greenlight_to_committee', ['projectId' => $project->id])['error'])->toBe('greenlight_stage_conflict')
        ->and(glCard($pia, $company, 'mark_greenlight_needs_development', ['projectId' => $project->id])['error'])->toBe('greenlight_stage_conflict');
    $call('add_greenlight_note', ['body' => 'Strong pitch']);

    expect(inCompany($company, fn () => CompanyActivity::query()->where('event', 'like', 'greenlight.%')->orderBy('created_at')->orderBy('id')->pluck('event')->all()))->toBe([
        'greenlight.started', 'greenlight.intake_changed', 'greenlight.approver_added', 'greenlight.approver_added', 'greenlight.manager_set',
        'greenlight.submitted', 'greenlight.quadrant_changed', 'greenlight.checklist_changed', 'greenlight.note_added',
    ]);
});

test('an external is offered no greenlight tool; a partner finds no pipeline', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$external]]);
    pipelineAt($project);
    $partner = makeCompany();
    $partnerOwner = memberOf($partner, 'owner');
    makePartnership($project, $partner, 'edit', people: [$partnerOwner]);

    expect(glCard($external, $company, 'get_greenlight', ['projectId' => $project->id])['error'])->toBe('tool_not_allowed')
        ->and(glCard($partnerOwner, $partner, 'get_greenlight', ['projectId' => $project->id])['error'])->toBe('not_found')
        ->and(glCard($partnerOwner, $partner, 'start_greenlight', ['projectId' => $project->id])['error'])->toBe('not_found');
});
