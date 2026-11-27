<?php

/*
| The voting rules (P3-plan.md I3; prototype `glStageDecide` L6312–L6333): at Initial review and
| Gut-check one yes passes; at Quadrant and Committee yes must outnumber no; abstentions count as
| having voted and never in the comparison; a tie or all abstentions is not approved. Each case is the
| last vote of a pool of the given size, so the stage decides itself.
*/

/**
 * @param  list<string>  $values  the pool's votes, in order; the last is cast through the route
 * @return array{0: mixed, 1: mixed}
 */
function decideWith(string $stage, array $values): array
{
    $company = makeCompany();
    $people = array_map(fn () => memberOf($company), $values);
    $project = makeProject($company);
    $committee = in_array($stage, ['quadrant', 'committee'], true);
    if ($committee) {
        seat($company, ...$people);
    }
    $earlier = array_map(fn (int $i) => [$people[$i], $values[$i]], array_keys(array_slice($values, 0, -1)));
    pipelineAt($project, $stage, approvers: $committee ? [] : [$stage => $people], votes: $earlier, scored: $stage === 'quadrant');
    $last = $people[count($people) - 1];
    $response = gl('PUT', $project, "/votes/$stage", $last, $company, ['round' => 1, 'value' => $values[count($values) - 1]])->assertOk();

    return [$response->json('data.pipeline.stage'), $response->json('data.pipeline.status')];
}

test('approver stages: one yes passes, however many no', function (string $stage, array $values, string $next) {
    expect(decideWith($stage, array_values(array_map(fn (mixed $v) => is_string($v) ? $v : '', $values))))->toBe([$next, 'open']);
})->with([
    'initial, 1 yes 2 no' => ['initial', ['no', 'no', 'yes'], 'gutcheck'],
    'initial, 1 yes' => ['initial', ['yes'], 'gutcheck'],
    'gutcheck, 1 yes 1 abstain 1 no' => ['gutcheck', ['abstain', 'no', 'yes'], 'quadrant'],
]);

test('approver stages: no yes at all is not approved, abstentions included', function (string $stage, array $values) {
    expect(decideWith($stage, array_values(array_map(fn (mixed $v) => is_string($v) ? $v : '', $values))))->toBe([$stage, 'passed']);
})->with([
    'initial, all no' => ['initial', ['no', 'no']],
    'initial, all abstain' => ['initial', ['abstain', 'abstain']],
    'gutcheck, no and abstain' => ['gutcheck', ['abstain', 'no']],
]);

test('quadrant and committee: yes must outnumber no; abstentions are left out', function (string $stage, array $values, array $expected) {
    expect(decideWith($stage, array_values(array_map(fn (mixed $v) => is_string($v) ? $v : '', $values))))->toBe($expected);
})->with([
    'quadrant 2–1' => ['quadrant', ['yes', 'no', 'yes'], ['ready', 'open']],
    'quadrant 1–0, 2 abstain' => ['quadrant', ['abstain', 'abstain', 'yes'], ['ready', 'open']],
    'committee 2 yes 1 no 2 abstain' => ['committee', ['yes', 'abstain', 'no', 'abstain', 'yes'], ['committee', 'greenlit']],
    'committee 1–0' => ['committee', ['yes'], ['committee', 'greenlit']],
]);

test('quadrant and committee: a tie or all abstentions is not approved', function (string $stage, array $values) {
    expect(decideWith($stage, array_values(array_map(fn (mixed $v) => is_string($v) ? $v : '', $values))))->toBe([$stage, 'passed']);
})->with([
    'committee 1–1' => ['committee', ['yes', 'no']],
    'committee 2–2' => ['committee', ['yes', 'no', 'no', 'yes']],
    'committee all abstain' => ['committee', ['abstain', 'abstain', 'abstain']],
    'quadrant 1–2' => ['quadrant', ['yes', 'no', 'no']],
    'quadrant 1–1, 1 abstain' => ['quadrant', ['abstain', 'no', 'yes']],
]);

test('a stage decides only when everyone in the pool has voted', function () {
    $company = makeCompany();
    [$a, $b, $c] = [memberOf($company), memberOf($company), memberOf($company)];
    seat($company, $a, $b, $c);
    $project = makeProject($company);
    pipelineAt($project, 'committee');

    gl('PUT', $project, '/votes/committee', $a, $company, ['round' => 1, 'value' => 'yes'])->assertOk()->assertJsonPath('data.pipeline.status', 'open');
    gl('PUT', $project, '/votes/committee', $b, $company, ['round' => 1, 'value' => 'yes'])->assertOk()->assertJsonPath('data.pipeline.status', 'open')
        ->assertJsonPath('data.pipeline.tally', ['yes' => 2, 'no' => 0, 'abstain' => 0, 'pool' => 3]);
    gl('PUT', $project, '/votes/committee', $c, $company, ['round' => 1, 'value' => 'no'])->assertOk()->assertJsonPath('data.pipeline.status', 'greenlit');
});
