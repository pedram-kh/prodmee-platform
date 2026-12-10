<?php

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;

/*
| The steps that run a pipeline (T1, T5, T6 and the steps that are not transitions): each guard, and
| each negative test eligible in every way but one.
*/

test('submit: the six required answers and an approver at both stages (BR12)', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $a = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    $intake = completeIntake();
    unset($intake['budget']);
    pipelineAt($project, 'submission', approvers: ['initial' => [$a], 'gutcheck' => [$a]], intake: $intake + ['budget' => '  ']);

    gl('POST', $project, '/submit', $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_intake_incomplete');
    gl('PATCH', $project, '/intake', $member, $company, ['fields' => ['budget' => '$1M']])->assertOk()->assertJsonPath('data.pipeline.intake.done', 6);
    gl('POST', $project, '/submit', $member, $company)->assertOk()->assertJsonPath('data.pipeline.stage', 'initial');
    gl('POST', $project, '/submit', $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_stage_conflict');
});

test('submit: no Gut-check approver who counts', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $a = memberOf($company);
    $gone = memberOf($company, 'member', [], 'disabled');
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project, 'submission', approvers: ['initial' => [$a], 'gutcheck' => [$gone]], intake: completeIntake());

    gl('POST', $project, '/submit', $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_approvers_missing');
});

test('the intake form keeps its answers, clears blank ones, and refuses keys it does not have', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member], 'genre' => 'drama', 'logline' => 'A tide.']);
    pipelineAt($project);

    $r = gl('PATCH', $project, '/intake', $member, $company, ['fields' => ['director' => ' Leo ', 'cast' => "One\nTwo"]])->assertOk();
    expect($r->json('data.pipeline.intake.fields'))->toEqual(['director' => 'Leo', 'cast' => "One\nTwo"])
        ->and($r->json('data.pipeline.intake.prefill.logline'))->toBe('A tide.');
    gl('PATCH', $project, '/intake', $member, $company, ['fields' => ['director' => '']])->assertOk()->assertJsonPath('data.pipeline.intake.fields', ['cast' => "One\nTwo"]);
    gl('PATCH', $project, '/intake', $member, $company, ['fields' => ['shoe_size' => '9']])->assertStatus(422);
    gl('PATCH', $project, '/intake', $member, $company, ['documentsProvided' => ['not_a_doc']])->assertStatus(422);
    gl('PATCH', $project, '/intake', $member, $company, ['fields' => ['director' => str_repeat('x', 501)]])->assertStatus(422);
    // The two rows are written in the same instant, so no column orders them: compare them as a set (R4).
    expect(inCompany($company, fn () => CompanyActivity::query()->where('event', 'greenlight.intake_changed')->pluck('properties')->all()))
        ->toEqualCanonicalizing([['fields' => ['director', 'cast']], ['fields' => ['director']]]);
});

test('approvers: an active owner, admin or member; the person is told; only while their stage is undecided', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $ann = memberOf($company);
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project, 'gutcheck');

    gl('POST', $project, '/approvers/initial', $member, $company, ['userId' => $ann->id])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_stage_decided');
    gl('POST', $project, '/approvers/gutcheck', $member, $company, ['userId' => $external->id])->assertStatus(422);
    gl('POST', $project, '/approvers/gutcheck', $member, $company, ['userId' => $ann->id])->assertOk();
    gl('POST', $project, '/approvers/gutcheck', $member, $company, ['userId' => $ann->id])->assertOk();
    expect(inCompany($company, fn () => GreenlightApprover::query()->count()))->toBe(1)
        ->and(Notification::query()->where('type', 'greenlight_approver_named')->where('user_id', $ann->id)->first()?->data)->toEqual(['project' => $project->id, 'stage' => 'gutcheck']);
});

test('C2: the last approver who counts cannot be removed once the pipeline left Submission', function () {
    $company = makeCompany();
    $member = memberOf($company);
    [$a, $b] = [memberOf($company), memberOf($company)];
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project, 'initial', approvers: ['initial' => [$a, $b], 'gutcheck' => [$a]]);

    gl('DELETE', $project, "/approvers/initial/{$b->id}", $member, $company)->assertOk();
    gl('DELETE', $project, "/approvers/initial/{$a->id}", $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_pool_empty');
    gl('DELETE', $project, "/approvers/gutcheck/{$a->id}", $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_pool_empty');
});

test('C2, every way but one: at Submission the last approver can go (submit asks for one again)', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $a = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project, 'submission', approvers: ['initial' => [$a]]);

    gl('DELETE', $project, "/approvers/initial/{$a->id}", $member, $company)->assertOk()->assertJsonPath('data.pipeline.approvers.initial', []);
});

test('send: all 22 items answered, flags allowed, and a committee (BR13)', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $c = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project, 'ready', answered: 21);

    gl('POST', $project, '/send', $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_checklist_incomplete');
    gl('PUT', $project, '/checklist/22', $member, $company, ['received' => 'no', 'result' => 'flag'])->assertOk()->assertJsonPath('data.pipeline.checklist.complete', true);
    gl('POST', $project, '/send', $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_no_committee');
    seat($company, $c);
    gl('POST', $project, '/send', $member, $company)->assertOk()->assertJsonPath('data.pipeline.stage', 'committee');
    expect(Notification::query()->where('type', 'greenlight_vote_needed')->where('user_id', $c->id)->first()?->data)->toEqual(['project' => $project->id, 'stage' => 'committee']);
});

test('a check-list item takes explicit values; only received and result count as answered', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project, 'submission');

    gl('PUT', $project, '/checklist/3', $member, $company, ['received' => 'yes', 'note' => 'Draft 4'])->assertOk()->assertJsonPath('data.pipeline.checklist.answered', 0);
    $r = gl('PUT', $project, '/checklist/3', $member, $company, ['result' => 'pass'])->assertOk();
    expect($r->json('data.pipeline.checklist.answered'))->toBe(1)
        ->and($r->json('data.pipeline.checklist.items.2'))->toBe(['itemNo' => 3, 'key' => 'script', 'received' => 'yes', 'result' => 'pass', 'note' => 'Draft 4']);
    gl('PUT', $project, '/checklist/23', $member, $company, ['received' => 'yes'])->assertNotFound();
    gl('PUT', $project, '/checklist/3', $member, $company, ['result' => 'maybe'])->assertStatus(422);
});

test('needs development: one more loop and a note in the log, at Ready only', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $mate = memberOf($company);
    $project = makeProject($company, ['people' => [$member, $mate]]);
    $gl = pipelineAt($project, 'ready');
    $other = makeProject($company, ['people' => [$member]]);
    pipelineAt($other, 'committee');

    gl('POST', $project, '/needs-development', $member, $company, ['note' => 'Rework the finance plan'])->assertOk()
        ->assertJsonPath('data.pipeline.devLoops', 1)->assertJsonPath('data.pipeline.stage', 'ready')
        ->assertJsonPath('data.pipeline.log.0.event', 'needs_dev')->assertJsonPath('data.pipeline.log.0.note', 'Rework the finance plan');
    gl('POST', $project, '/needs-development', $member, $company)->assertOk()->assertJsonPath('data.pipeline.devLoops', 2);
    gl('POST', $other, '/needs-development', $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_stage_conflict');
    expect(freshPipeline($gl)->dev_loops)->toBe(2)
        ->and(Notification::query()->where('type', 'greenlight_needs_development')->where('user_id', $mate->id)->count())->toBe(2);
});

test('the manager is an active owner, admin or member, or nobody', function () {
    $company = makeCompany();
    $member = memberOf($company, 'member', ['name' => 'Pia']);
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project);

    gl('PUT', $project, '/manager', $member, $company, ['userId' => $external->id])->assertStatus(422);
    gl('PUT', $project, '/manager', $member, $company, ['userId' => $member->id])->assertOk()->assertJsonPath('data.pipeline.manager.name', 'Pia');
    gl('PUT', $project, '/manager', $member, $company, ['userId' => null])->assertOk()->assertJsonPath('data.pipeline.manager', null);
    expect(inCompany($company, fn () => Greenlight::query()->value('manager_id')))->toBeNull();
});

test('quadrants: score and note change separately; a score can be cleared', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project);

    gl('PUT', $project, '/quadrants/finance', $member, $company, ['score' => 'weak'])->assertOk();
    $r = gl('PUT', $project, '/quadrants/finance', $member, $company, ['note' => 'Thin pre-sales'])->assertOk();
    expect($r->json('data.pipeline.quadrants.1.mine'))->toBe(['score' => 'weak', 'note' => 'Thin pre-sales'])
        ->and($r->json('data.pipeline.quadrants.1.tally'))->toBe(['strong' => 0, 'ok' => 0, 'weak' => 1]);
    gl('PUT', $project, '/quadrants/finance', $member, $company, ['score' => null])->assertOk()->assertJsonPath('data.pipeline.quadrants.1.mine.score', null);
    gl('PUT', $project, '/quadrants/finance', $member, $company, ['score' => 'great'])->assertStatus(422);
});

test('notes: insiders add; the author edits; the author or a manager removes', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $pia = memberOf($company);
    $leo = memberOf($company);
    $project = makeProject($company, ['people' => [$pia, $leo]]);
    pipelineAt($project);

    $note = jsonString(gl('POST', $project, '/notes', $pia, $company, ['body' => 'Strong pitch'])->assertCreated(), 'data.pipeline.notes.0.id');
    gl('PATCH', $project, "/notes/$note", $leo, $company, ['body' => 'Mine now'])->assertForbidden();
    gl('DELETE', $project, "/notes/$note", $leo, $company)->assertForbidden();
    gl('PATCH', $project, "/notes/$note", $pia, $company, ['body' => 'Strong pitch, weak budget'])->assertOk()->assertJsonPath('data.pipeline.notes.0.body', 'Strong pitch, weak budget');
    gl('POST', $project, '/notes', $pia, $company, ['body' => '   '])->assertStatus(422);
    gl('DELETE', $project, "/notes/$note", $owner, $company)->assertOk()->assertJsonPath('data.pipeline.notes', []);
});
