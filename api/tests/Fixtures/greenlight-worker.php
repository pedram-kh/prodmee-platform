<?php

/*
| A second process for the greenlight concurrency tests (P3, "Concurrency"): it boots the application
| with the test environment it was given (never api/.env), casts one vote or closes one stage inside
| the named company, and prints the outcome as JSON. CH-011 X8b: also cancels a pipeline (`cancel`) or
| writes an intake answer (`intake`, the answer in `value`).
|
| Arguments: company id, greenlight id, action (vote|close|cancel|intake), stage, round, actor id,
| value (vote; intake).
*/

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Actions\Voting;
use App\Domain\Greenlight\Exceptions\NotCancellable;
use App\Domain\Greenlight\Exceptions\NoVotes;
use App\Domain\Greenlight\Exceptions\QuorumMissing;
use App\Domain\Greenlight\Exceptions\VoteClosed;
use App\Domain\Greenlight\Models\Greenlight;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;

require __DIR__.'/../../vendor/autoload.php';
/** @var Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $companyId, $greenlightId, $action, $stage, $round, $actorId] = $argv;
$value = $argv[7] ?? 'yes';

$outcome = $app->make(CurrentCompany::class)->runAs($companyId, function () use ($app, $greenlightId, $action, $stage, $round, $actorId, $value): string {
    $greenlight = Greenlight::query()->findOrFail($greenlightId);
    try {
        match ($action) {
            'vote' => $app->make(Voting::class)->vote($greenlight, $stage, (int) $round, $value, $actorId),
            'close' => $app->make(Voting::class)->close($greenlight, $stage, (int) $round, $actorId),
            'cancel' => $app->make(RunPipeline::class)->cancel($greenlight, $actorId),
            'intake' => $app->make(RunPipeline::class)->intake($greenlight, ['logline' => $value], null, $actorId),
            default => throw new InvalidArgumentException("Unknown action {$action}"),
        };

        return 'done';
    } catch (NotCancellable) {
        return 'not_cancellable';
    } catch (ModelNotFoundException) {
        return 'gone';
    } catch (VoteClosed) {
        return 'closed';
    } catch (QuorumMissing) {
        return 'quorum';
    } catch (NoVotes) {
        return 'no_votes';
    }
});

echo json_encode(['outcome' => $outcome]);
