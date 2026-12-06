<?php

/*
| A second process for the deal concurrency tests (P4 run 2, Clearance Q1): it boots the application
| with the test environment it was given (never api/.env), runs one writer's accept or one company's
| withdraw, and prints the outcome as JSON.
|
| Arguments: action (accept|withdraw), offer id, writer profile id (accept) or company id
| (withdraw), actor user id (withdraw).
*/

use App\Domain\Content\Actions\ManageOffers;
use App\Domain\Content\Actions\WriterDeals;
use App\Domain\Content\Exceptions\OfferNotOpen;
use App\Domain\Content\Exceptions\StoryNotAvailable;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\WriterProfile;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

require __DIR__.'/../../vendor/autoload.php';
/** @var Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $action, $offerId, $who] = $argv;
$actor = $argv[4] ?? '';

try {
    if ($action === 'accept') {
        $app->make(WriterDeals::class)->accept(WriterProfile::query()->findOrFail($who), $offerId, null);
    } else {
        $app->make(CurrentCompany::class)->runAs($who, fn () => $app->make(ManageOffers::class)->withdraw(Offer::query()->findOrFail($offerId), $who, $actor));
    }
    $outcome = 'done';
} catch (OfferNotOpen) {
    $outcome = 'offer_not_open';
} catch (StoryNotAvailable) {
    $outcome = 'story_not_available';
} catch (Throwable $e) {
    // Anything else is reported, never hidden: the test expects only the outcomes above.
    $outcome = 'error: '.$e::class.': '.$e->getMessage();
}

echo json_encode(['outcome' => $outcome]);
