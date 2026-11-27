<?php

use App\Domain\Greenlight\Models\GreenlightEvent;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;

/*
| A project from submission to greenlit through the routes (P3 exit: "a project goes from submission to
| greenlit"; T0–T5, T3b), and what each step writes: the decision log, the company log, notifications.
*/

test('a project goes from submission to greenlit', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga']);
    $producer = memberOf($company, 'member', ['name' => 'Pia']);
    $ann = memberOf($company, 'member', ['name' => 'Ann']);
    $ben = memberOf($company, 'member', ['name' => 'Ben']);
    $c1 = memberOf($company, 'member', ['name' => 'Cid']);
    $c2 = memberOf($company, 'member', ['name' => 'Dee']);
    $c3 = memberOf($company, 'member', ['name' => 'Eve']);
    seat($company, $c1, $c2, $c3);
    $project = makeProject($company, ['title' => 'Tidewater', 'people' => [$producer]]);

    // T0: start; the intake form; two approvers.
    gl('POST', $project, '', $producer, $company)->assertCreated()->assertJsonPath('data.pipeline.stage', 'submission')->assertJsonPath('data.pipeline.round', 1);
    gl('PATCH', $project, '/intake', $producer, $company, ['fields' => completeIntake(), 'documentsProvided' => ['synopsis', 'script']])
        ->assertOk()->assertJsonPath('data.pipeline.intake.complete', true)->assertJsonPath('data.pipeline.intake.documentsProvided', ['script', 'synopsis']);
    gl('POST', $project, '/approvers/initial', $producer, $company, ['userId' => $ann->id])->assertOk();
    gl('POST', $project, '/approvers/gutcheck', $producer, $company, ['userId' => $ben->id])->assertOk();

    // T1: to Initial review; Ann is asked to vote.
    gl('POST', $project, '/submit', $producer, $company)->assertOk()->assertJsonPath('data.pipeline.stage', 'initial');
    expect(Notification::query()->where('type', 'greenlight_vote_needed')->where('user_id', $ann->id)->count())->toBe(1);

    // T2 + T3a: Ann's yes decides Initial review (everyone in its pool voted); then Gut-check.
    gl('PUT', $project, '/votes/initial', $ann, $company, ['round' => 1, 'value' => 'yes'])->assertOk()->assertJsonPath('data.pipeline.stage', 'gutcheck');
    gl('PUT', $project, '/votes/gutcheck', $ben, $company, ['round' => 1, 'value' => 'yes'])->assertOk()->assertJsonPath('data.pipeline.stage', 'quadrant');
    expect(Notification::query()->where('type', 'greenlight_vote_needed')->whereIn('user_id', [$c1->id, $c2->id, $c3->id])->count())->toBe(3);

    // Quadrant: the vote opens once the four quadrants are scored.
    foreach (['creative' => 'strong', 'finance' => 'ok', 'production' => 'ok', 'business' => 'weak'] as $q => $score) {
        gl('PUT', $project, "/quadrants/$q", $producer, $company, ['score' => $score, 'note' => "Note on $q"])->assertOk();
    }
    gl('PUT', $project, '/votes/quadrant', $c1, $company, ['round' => 1, 'value' => 'yes'])->assertOk();
    gl('PUT', $project, '/votes/quadrant', $c2, $company, ['round' => 1, 'value' => 'abstain'])->assertOk();
    gl('PUT', $project, '/votes/quadrant', $c3, $company, ['round' => 1, 'value' => 'no'])->assertOk()->assertJsonPath('data.pipeline.stage', 'quadrant')->assertJsonPath('data.pipeline.status', 'passed');

    // Not approved 1–1 at Quadrant: the owner reconsiders, round 2; the committee votes again.
    gl('POST', $project, '/reconsider', $owner, $company, ['stage' => 'quadrant', 'round' => 1])->assertOk()->assertJsonPath('data.pipeline.round', 2)->assertJsonPath('data.pipeline.status', 'open');
    gl('PUT', $project, '/votes/quadrant', $c1, $company, ['round' => 2, 'value' => 'yes'])->assertOk();
    gl('PUT', $project, '/votes/quadrant', $c2, $company, ['round' => 2, 'value' => 'yes'])->assertOk();
    gl('PUT', $project, '/votes/quadrant', $c3, $company, ['round' => 2, 'value' => 'no'])->assertOk()->assertJsonPath('data.pipeline.stage', 'ready');

    // Ready: the 22 items, then the committee.
    for ($i = 1; $i <= 22; $i++) {
        gl('PUT', $project, "/checklist/$i", $producer, $company, ['received' => 'yes', 'result' => $i === 8 ? 'flag' : 'pass'])->assertOk();
    }
    gl('POST', $project, '/send', $producer, $company)->assertOk()->assertJsonPath('data.pipeline.stage', 'committee')->assertJsonPath('data.pipeline.checklist.flags', 1);

    // T3b: 2–1 at the committee: greenlit.
    gl('PUT', $project, '/votes/committee', $c1, $company, ['round' => 1, 'value' => 'yes'])->assertOk();
    gl('PUT', $project, '/votes/committee', $c2, $company, ['round' => 1, 'value' => 'no'])->assertOk();
    $done = gl('PUT', $project, '/votes/committee', $c3, $company, ['round' => 1, 'value' => 'yes'])->assertOk();

    $done->assertJsonPath('data.pipeline.status', 'greenlit')->assertJsonPath('data.pipeline.stage', 'committee');
    expect(array_column(jsonRows($done, 'data.pipeline.log'), 'event'))->toBe(['greenlit', 'sent_to_committee', 'approved', 'reconsidered', 'rejected', 'approved', 'approved', 'submitted'])
        ->and($done->json('data.pipeline.log.0.tally'))->toBe(['no' => 1, 'yes' => 2, 'pool' => 3, 'abstain' => 0, 'closed_early' => false])
        ->and(inCompany($company, fn () => GreenlightEvent::query()->count()))->toBe(8)
        ->and(Notification::query()->where('type', 'greenlight_decided')->whereJsonContains('data->outcome', 'greenlit')->pluck('user_id')->sort()->values()->all())
        ->toEqual(collect([$producer->id, $ann->id, $ben->id, $c1->id, $c2->id])->sort()->values()->all())
        // The project's stage is not touched (P2 = A).
        ->and($project->refresh()->stage)->toBe('idea')
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'greenlight.voted')->count()))->toBe(11)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'greenlight.decided')->count()))->toBe(5);
});

test('GET before the start answers no pipeline and whether the person may start it', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);

    glShow($project, $member, $company)->assertOk()
        ->assertJsonPath('data.pipeline', null)
        ->assertJsonPath('data.can.start', true)
        ->assertJsonPath('data.project.title', 'A project');
    gl('POST', $project, '', $member, $company)->assertCreated();
    gl('POST', $project, '', $member, $company)->assertStatus(409)->assertJsonPath('error.code', 'greenlight_exists');
});

test('an archived project cannot start a pipeline, and its pipeline is read-only', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $project = makeProject($company);
    $other = makeProject($company);
    pipelineAt($other, 'submission');
    inCompany($company, fn () => $project->delete());
    inCompany($company, fn () => $other->delete());

    gl('POST', $project, '', $owner, $company)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    glShow($other, $owner, $company)->assertOk()->assertJsonPath('data.can.run', false);
    gl('PATCH', $other, '/intake', $owner, $company, ['fields' => ['director' => 'X']])->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
});
