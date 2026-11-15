<?php

/*
| A second process for ConcurrentStageMoveTest (P2-01, D4): it boots the application with the test
| environment it was given (never api/.env), makes one stage move inside the named company, and
| prints the outcome as JSON. Two real processes, two real connections: the only way to show that
| the database, not PHP, decides which of two simultaneous moves wins.
|
| Arguments: company id, project id, from, to, actor id.
*/

use App\Domain\Slate\Actions\MoveProjectStage;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Exceptions\StageConflict;
use App\Domain\Slate\Models\Project;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

require __DIR__.'/../../vendor/autoload.php';
/** @var Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $companyId, $projectId, $from, $to, $actorId] = $argv;

$outcome = $app->make(CurrentCompany::class)->runAs($companyId, function () use ($app, $projectId, $from, $to, $actorId): string {
    $project = Project::query()->withTrashed()->findOrFail($projectId);
    try {
        $app->make(MoveProjectStage::class)($project, $from, $to, $actorId);

        return 'moved';
    } catch (StageConflict) {
        return 'conflict';
    } catch (ProjectArchived) {
        return 'archived';
    }
});

echo json_encode(['outcome' => $outcome]);
