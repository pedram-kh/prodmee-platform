<?php

use App\Domain\Greenlight\Models\Greenlight;

/*
| One writer of a pipeline's state (P3-plan.md "The state machine"): only Actions\Transitions updates
| `greenlights` (every move a conditional UPDATE naming its starting state; CH-011 X8b: the one
| delete, a conditional DELETE naming its state, is there too); stage, status, round,
| dev_loops and the decision fields are never mass-assignable.
*/

test('only Transitions updates or deletes the greenlights table', function () {
    $offences = [];
    foreach (appSources() as $path => $source) {
        if (! str_contains($path, '/Domain/') || str_ends_with($path, 'Domain/Greenlight/Actions/Transitions.php')) {
            continue;
        }
        if (preg_match('/Greenlight::query\(\)[^;]*->\s*(update|increment|decrement|upsert|insert|delete|forceDelete)\s*\(/s', $source) === 1) {
            $offences[] = $path;
        }
    }

    expect($offences)->toBe([]);
});

test('a pipeline\'s state is not mass-assignable', function () {
    expect((new Greenlight)->getFillable())->toBe(['project_id', 'manager_id', 'created_by']);
});
