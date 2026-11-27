<?php

use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\GreenlightVote;

/*
| Casting a vote (T2): only the stage's pool, only the open stage and round, Quadrant only once all
| four are scored (the prototype's Sícala bypass, L2926, closed), a vote changes until decided, and a
| person who left the pool no longer counts. Each negative test is eligible in every way but one.
*/

test('someone outside the stage pool may not vote: 403, nothing stored', function () {
    $company = makeCompany();
    $approver = memberOf($company);
    $committee = memberOf($company);
    seat($company, $committee);
    $project = makeProject($company);
    $gl = pipelineAt($project, 'initial', approvers: ['initial' => [$approver]]);

    // A committee member at an approver stage (BR7).
    gl('PUT', $project, '/votes/initial', $committee, $company, ['round' => 1, 'value' => 'yes'])->assertForbidden();
    expect(inCompany($company, fn () => GreenlightVote::query()->where('greenlight_id', $gl->id)->count()))->toBe(0);
});

test('a vote names the open stage and round, or it is refused: 409', function () {
    $company = makeCompany();
    $a = memberOf($company);
    $b = memberOf($company);
    $project = makeProject($company);
    pipelineAt($project, 'initial', round: 2, approvers: ['initial' => [$a, $b], 'gutcheck' => [$a]]);

    gl('PUT', $project, '/votes/initial', $a, $company, ['round' => 1, 'value' => 'yes'])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_vote_closed');
    gl('PUT', $project, '/votes/gutcheck', $a, $company, ['round' => 2, 'value' => 'yes'])->assertStatus(409);
    gl('PUT', $project, '/votes/initial', $a, $company, ['round' => 2, 'value' => 'maybe'])->assertStatus(422);
    gl('PUT', $project, '/votes/initial', $a, $company, ['round' => 2, 'value' => 'yes'])->assertOk();
});

test('Quadrant: the vote opens only with all four quadrants scored', function () {
    $company = makeCompany();
    $c = memberOf($company);
    $insider = memberOf($company, 'admin');
    seat($company, $c, memberOf($company));
    $project = makeProject($company);
    pipelineAt($project, 'quadrant');
    foreach (['creative', 'finance', 'production'] as $q) {
        gl('PUT', $project, "/quadrants/$q", $insider, $company, ['score' => 'strong'])->assertOk();
    }

    gl('PUT', $project, '/votes/quadrant', $c, $company, ['round' => 1, 'value' => 'yes'])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_quadrants_unscored');
    gl('PUT', $project, '/quadrants/business', $insider, $company, ['score' => 'weak'])->assertOk();
    gl('PUT', $project, '/votes/quadrant', $c, $company, ['round' => 1, 'value' => 'yes'])->assertOk();
});

test('a vote can be changed until the stage is decided', function () {
    $company = makeCompany();
    [$a, $b, $c] = [memberOf($company), memberOf($company), memberOf($company)];
    seat($company, $a, $b, $c);
    $project = makeProject($company);
    $gl = pipelineAt($project, 'committee');

    gl('PUT', $project, '/votes/committee', $a, $company, ['round' => 1, 'value' => 'no'])->assertOk();
    gl('PUT', $project, '/votes/committee', $a, $company, ['round' => 1, 'value' => 'yes'])->assertOk()->assertJsonPath('data.pipeline.tally.yes', 1);
    expect(inCompany($company, fn () => GreenlightVote::query()->where('greenlight_id', $gl->id)->pluck('value')->all()))->toBe(['yes']);
});

test('someone removed from the committee after voting no longer counts (BR8)', function () {
    $company = makeCompany();
    [$a, $b, $c] = [memberOf($company), memberOf($company), memberOf($company)];
    seat($company, $a, $b, $c);
    $project = makeProject($company);
    pipelineAt($project, 'committee', votes: [[$a, 'no'], [$b, 'no']]);
    inCompany($company, fn () => CommitteeMember::query()->where('user_id', $b->id)->delete());

    // The pool is now a and c; b's stored no no longer counts: a changes to yes, c votes yes, 2–0.
    gl('PUT', $project, '/votes/committee', $a, $company, ['round' => 1, 'value' => 'yes'])->assertOk()->assertJsonPath('data.pipeline.tally', ['yes' => 1, 'no' => 0, 'abstain' => 0, 'pool' => 2]);
    gl('PUT', $project, '/votes/committee', $c, $company, ['round' => 1, 'value' => 'yes'])->assertOk()->assertJsonPath('data.pipeline.status', 'greenlit');
});

test('a disabled member leaves the pool at once', function () {
    $company = makeCompany();
    $a = memberOf($company);
    $gone = memberOf($company);
    seat($company, $a, $gone);
    $project = makeProject($company);
    pipelineAt($project, 'committee');
    membershipOf($company, $gone)->forceFill(['status' => 'disabled'])->save();

    gl('PUT', $project, '/votes/committee', $a, $company, ['round' => 1, 'value' => 'yes'])->assertOk()->assertJsonPath('data.pipeline.status', 'greenlit');
});
