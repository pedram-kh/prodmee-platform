<?php

/*
| Closing a vote early (T4; prototype L6575 with P3's quorum ruling): managers only; at Initial review
| and Gut-check after one vote; at Quadrant and Committee only once more than half the current pool has
| voted (409 greenlight_quorum_missing); never with no vote, never twice.
*/

test('an admin closes an approver stage after one vote', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    [$a, $b, $c] = [memberOf($company), memberOf($company), memberOf($company)];
    $project = makeProject($company);
    pipelineAt($project, 'initial', approvers: ['initial' => [$a, $b, $c], 'gutcheck' => [$a]], votes: [[$a, 'yes']]);

    $r = gl('POST', $project, '/close', $admin, $company, ['stage' => 'initial', 'round' => 1])->assertOk()->assertJsonPath('data.pipeline.stage', 'gutcheck');
    expect($r->json('data.pipeline.log.0.tally'))->toBe(['no' => 0, 'yes' => 1, 'pool' => 3, 'abstain' => 0, 'closed_early' => true]);
});

test('a member may not close a vote (BR10): 403', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $a = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    pipelineAt($project, 'initial', approvers: ['initial' => [$a, $member]], votes: [[$a, 'yes']]);

    gl('POST', $project, '/close', $member, $company, ['stage' => 'initial', 'round' => 1])->assertForbidden();
});

test('nobody has voted: the vote cannot be closed', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $a = memberOf($company);
    $project = makeProject($company);
    pipelineAt($project, 'gutcheck', approvers: ['gutcheck' => [$a]]);

    gl('POST', $project, '/close', $owner, $company, ['stage' => 'gutcheck', 'round' => 1])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_no_votes');
});

test('P3 quorum: at Quadrant and Committee a close needs votes from more than half the current pool', function (string $stage) {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $pool = array_map(fn () => memberOf($company), range(1, 4));
    seat($company, ...$pool);
    $project = makeProject($company);
    pipelineAt($project, $stage, votes: [[$pool[0], 'yes'], [$pool[1], 'yes']], scored: true);

    // 2 of 4 is half, not more than half.
    gl('POST', $project, '/close', $admin, $company, ['stage' => $stage, 'round' => 1])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_quorum_missing');
    gl('PUT', $project, "/votes/$stage", $pool[2], $company, ['round' => 1, 'value' => 'abstain'])->assertOk();
    // 3 of 4: an abstention counts as having voted.
    gl('POST', $project, '/close', $admin, $company, ['stage' => $stage, 'round' => 1])->assertOk()->assertJsonPath('data.pipeline.log.0.event', $stage === 'committee' ? 'greenlit' : 'approved');
})->with(['quadrant', 'committee']);

test('P3 quorum, every way but one: someone who left the pool does not count toward it', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    [$a, $b, $c] = [memberOf($company), memberOf($company), memberOf($company)];
    seat($company, $a, $b, $c);
    $project = makeProject($company);
    pipelineAt($project, 'committee', votes: [[$a, 'yes'], [$b, 'yes']]);
    membershipOf($company, $b)->forceFill(['status' => 'disabled'])->save();

    // Pool a, c: one vote of two is not more than half.
    gl('POST', $project, '/close', $admin, $company, ['stage' => 'committee', 'round' => 1])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_quorum_missing');
});

test('a closed vote cannot be closed again, or voted on', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    [$a, $b] = [memberOf($company), memberOf($company)];
    $project = makeProject($company);
    pipelineAt($project, 'initial', approvers: ['initial' => [$a, $b], 'gutcheck' => [$a]], votes: [[$a, 'yes']]);

    gl('POST', $project, '/close', $admin, $company, ['stage' => 'initial', 'round' => 1])->assertOk();
    gl('POST', $project, '/close', $admin, $company, ['stage' => 'initial', 'round' => 1])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_vote_closed');
    gl('PUT', $project, '/votes/initial', $b, $company, ['round' => 1, 'value' => 'no'])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_vote_closed');
});
