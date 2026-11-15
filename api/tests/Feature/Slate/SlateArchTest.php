<?php

use App\Domain\Slate\Models\Project;

/*
| Rules of the Slate's code that tests of behaviour cannot see (P2-01; STANDARDS §4.6).
*/

test('the stage is written only by MoveProjectStage (and set to idea by CreateProject)', function () {
    $writers = [];
    foreach (appSources() as $path => $source) {
        if (preg_match('/->stage\s*=[^=>]|update\(\[[^\]]*\'stage\'/s', $source) === 1) {
            $writers[] = $path;
        }
    }

    expect($writers)->toBe([
        'app/Domain/Slate/Actions/CreateProject.php',
        'app/Domain/Slate/Actions/MoveProjectStage.php',
    ]);
});

test('the stage is not a fillable field, so no mass assignment can change it', function () {
    expect(Project::EDITABLE)->not->toContain('stage')
        ->and((new Project)->getFillable())->not->toContain('stage');
});
