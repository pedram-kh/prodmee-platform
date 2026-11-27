<?php

use App\Domain\Greenlight\Models\GreenlightVote;

/*
| Reopen (T7) and reconsider (T8), P3 = A: a new round; the old round's votes are kept and shown,
| never counted. Managers only. At the committee, reconsider leaves the pipeline open at Committee (the
| prototype's status/stage mismatch, L6447, fixed).
*/

test('reopen: a greenlit committee vote opens in round 2; the old votes are kept and not counted (BR9)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    [$a, $b] = [memberOf($company), memberOf($company)];
    seat($company, $a, $b);
    $project = makeProject($company);
    $gl = pipelineAt($project, 'committee', 'greenlit', votes: [[$a, 'yes'], [$b, 'yes']]);

    $r = gl('POST', $project, '/reopen', $owner, $company, ['round' => 1])->assertOk()
        ->assertJsonPath('data.pipeline.status', 'open')->assertJsonPath('data.pipeline.round', 2)
        ->assertJsonPath('data.pipeline.tally', ['yes' => 0, 'no' => 0, 'abstain' => 0, 'pool' => 2]);
    expect(array_column(jsonRows($r, 'data.pipeline.votes'), 'round'))->toBe([1, 1]);

    // One vote of round 2 does not decide (round 1's yes votes do not count).
    gl('PUT', $project, '/votes/committee', $a, $company, ['round' => 2, 'value' => 'no'])->assertOk()->assertJsonPath('data.pipeline.status', 'open');
    gl('PUT', $project, '/votes/committee', $b, $company, ['round' => 2, 'value' => 'no'])->assertOk()->assertJsonPath('data.pipeline.status', 'passed');
    expect(inCompany($company, fn () => GreenlightVote::query()->where('greenlight_id', $gl->id)->count()))->toBe(4);
});

test('reconsider at the committee: open at Committee in a new round', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $a = memberOf($company);
    seat($company, $a);
    $project = makeProject($company);
    pipelineAt($project, 'committee', 'passed', votes: [[$a, 'no']]);

    gl('POST', $project, '/reconsider', $admin, $company, ['stage' => 'committee', 'round' => 1])->assertOk()
        ->assertJsonPath('data.pipeline.stage', 'committee')->assertJsonPath('data.pipeline.status', 'open')
        ->assertJsonPath('data.pipeline.round', 2)->assertJsonPath('data.pipeline.droppedAtStage', null)
        ->assertJsonPath('data.pipeline.log.0.event', 'reconsidered');
});

test('reopen and reconsider: managers only, and only from the state they name', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project, 'committee', 'greenlit');
    $other = makeProject($company);
    pipelineAt($other, 'gutcheck', 'passed', round: 2);

    gl('POST', $project, '/reopen', $member, $company, ['round' => 1])->assertForbidden();
    gl('POST', $project, '/reopen', $owner, $company, ['round' => 2])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_stage_conflict');
    gl('POST', $project, '/reconsider', $owner, $company, ['stage' => 'committee', 'round' => 1])->assertStatus(409);
    gl('POST', $other, '/reopen', $owner, $company, ['round' => 2])->assertStatus(409);
    gl('POST', $other, '/reconsider', $owner, $company, ['stage' => 'initial', 'round' => 2])->assertStatus(409);
    gl('POST', $other, '/reconsider', $owner, $company, ['stage' => 'gutcheck', 'round' => 2])->assertOk()->assertJsonPath('data.pipeline.round', 3);
});
