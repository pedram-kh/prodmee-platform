<?php

use App\Domain\Greenlight\Models\GreenlightQuadrantScore;

/*
| Each person's own quadrant score (P3 walk, Pedram's ruling D1–D5): one row per person; insiders and
| committee members score (D2); everyone who views sees every score by name, with a tally among people
| who count (D3); the Quadrant vote opens when each quadrant has a score by someone who still counts (D4).
*/

test('D1: two people score the same quadrant: two rows, neither overwrites the other', function () {
    $company = makeCompany();
    $pia = memberOf($company, 'member', ['name' => 'Pia']);
    $leo = memberOf($company, 'member', ['name' => 'Leo']);
    $project = makeProject($company, ['people' => [$pia, $leo]]);
    $gl = pipelineAt($project, 'quadrant');

    gl('PUT', $project, '/quadrants/creative', $pia, $company, ['score' => 'strong', 'note' => 'Love it'])->assertOk();
    $r = gl('PUT', $project, '/quadrants/creative', $leo, $company, ['score' => 'ok'])->assertOk();
    expect($r->json('data.pipeline.quadrants.0.tally'))->toBe(['strong' => 1, 'ok' => 1, 'weak' => 0])
        ->and($r->json('data.pipeline.quadrants.0.mine'))->toBe(['score' => 'ok', 'note' => null])
        ->and(array_column(array_column(jsonRows($r, 'data.pipeline.quadrants.0.scores'), 'person'), 'name'))->toBe(['Pia', 'Leo'])
        ->and(inCompany($company, fn () => GreenlightQuadrantScore::query()->where('greenlight_id', $gl->id)->count()))->toBe(2);
});

test('D2: a committee member not on the project scores; an approver who is neither may not', function () {
    $company = makeCompany();
    $cid = memberOf($company);
    $ann = memberOf($company);
    seat($company, $cid);
    $project = makeProject($company);
    pipelineAt($project, 'quadrant', approvers: ['initial' => [$ann]]);

    gl('PUT', $project, '/quadrants/finance', $cid, $company, ['score' => 'weak'])->assertOk()->assertJsonPath('data.can.score', true);
    gl('PUT', $project, '/quadrants/finance', $ann, $company, ['score' => 'weak'])->assertForbidden();
    glShow($project, $ann, $company)->assertOk()->assertJsonPath('data.can.score', false)->assertJsonPath('data.pipeline.quadrants.1.tally.weak', 1);
});

test('D2: an external on the project and a partner never reach the scores', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$external]]);
    pipelineAt($project, 'quadrant');
    $partner = makeCompany();
    $partnerOwner = memberOf($partner, 'owner');
    makePartnership($project, $partner, 'edit', people: [$partnerOwner]);

    gl('PUT', $project, '/quadrants/finance', $external, $company, ['score' => 'ok'])->assertNotFound();
    gl('PUT', $project, '/quadrants/finance', $partnerOwner, $partner, ['score' => 'ok'])->assertNotFound();
});

test('D4: a quadrant scored only by someone who no longer counts keeps the vote closed (BR20)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $gone = memberOf($company);
    $c = memberOf($company);
    seat($company, $c, memberOf($company));
    $project = makeProject($company);
    pipelineAt($project, 'quadrant');
    foreach (['creative', 'finance', 'production'] as $q) {
        gl('PUT', $project, "/quadrants/$q", $owner, $company, ['score' => 'ok'])->assertOk();
    }
    gl('PUT', $project, '/quadrants/business', $gone, $company, ['score' => 'strong'])->assertNotFound();
    seat($company, $gone);
    gl('PUT', $project, '/quadrants/business', $gone, $company, ['score' => 'strong'])->assertOk()->assertJsonPath('data.pipeline.quadrantsScored', true);
    membershipOf($company, $gone)->forceFill(['status' => 'disabled'])->save();

    gl('PUT', $project, '/votes/quadrant', $c, $company, ['round' => 1, 'value' => 'yes'])->assertStatus(409)->assertJsonPath('error.code', 'greenlight_quadrants_unscored');
    glShow($project, $c, $company)->assertOk()->assertJsonPath('data.pipeline.quadrantsScored', false)->assertJsonPath('data.pipeline.quadrants.3.tally.strong', 0);
    // Every way but one: an active score on that quadrant opens the vote.
    gl('PUT', $project, '/quadrants/business', $owner, $company, ['score' => 'weak'])->assertOk();
    gl('PUT', $project, '/votes/quadrant', $c, $company, ['round' => 1, 'value' => 'yes'])->assertOk();
});

test('D5: Sícala scores the person\'s own quadrant and reads every score by name', function () {
    $company = makeCompany();
    $pia = memberOf($company, 'member', ['name' => 'Pia']);
    $cid = memberOf($company, 'member', ['name' => 'Cid']);
    seat($company, $cid);
    $project = makeProject($company, ['people' => [$pia]]);
    pipelineAt($project, 'quadrant');

    glConfirm($cid, $company, 'score_greenlight_quadrant', ['projectId' => $project->id, 'quadrant' => 'creative', 'score' => 'strong']);
    glConfirm($pia, $company, 'score_greenlight_quadrant', ['projectId' => $project->id, 'quadrant' => 'creative', 'score' => 'weak', 'note' => 'Too long']);
    /** @var array{quadrants: list<array{scores: list<array{name: string, score: string|null}>}>} $read */
    $read = glConfirm($pia, $company, 'get_greenlight', ['projectId' => $project->id])['result'];
    expect(array_column($read['quadrants'][0]['scores'], 'name'))->toBe(['Cid', 'Pia'])
        ->and(array_column($read['quadrants'][0]['scores'], 'score'))->toBe(['Strong', 'Weak']);
});
