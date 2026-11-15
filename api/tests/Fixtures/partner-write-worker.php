<?php

/*
| A second process for ConcurrentPartnerWriteTest (P2-02 half 2, C2): it boots the application with
| the test environment it was given (never api/.env), enters the partner company as the given
| member (the membership the test created), finds the shared project through PartnerAccess and
| makes one partner write through PartnerWrite, printing the outcome as JSON.
|
| Arguments: partner company id, membership id, role, user id, project id, write (title|tick).
*/

use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Actions\SetChecklistItem;
use App\Domain\Slate\Actions\UpdateProject;
use App\Domain\Slate\Services\PartnerAccess;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

require __DIR__.'/../../vendor/autoload.php';
/** @var Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $companyId, $membershipId, $role, $userId, $projectId, $write] = $argv;

$current = $app->make(CurrentCompany::class);
$current->enterAsMember($companyId, $membershipId, $role, $userId);
$project = $app->make(PartnerAccess::class)->find($projectId);
if ($project === null) {
    echo json_encode(['outcome' => 'not_visible']);
    exit(0);
}
try {
    $app->make(PartnerWrite::class)->run($project, fn () => $write === 'title'
        ? $app->make(UpdateProject::class)($project, ['title' => 'Written by the partner'], $userId)
        : $app->make(SetChecklistItem::class)($project, 'dev_deck', true, $userId));
    $outcome = 'written';
} catch (NotFoundHttpException) {
    $outcome = 'not_found';
} catch (AuthorizationException) {
    $outcome = 'forbidden';
}

echo json_encode(['outcome' => $outcome]);
