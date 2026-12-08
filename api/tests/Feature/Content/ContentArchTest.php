<?php

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Content\Models\StoryInterest;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Tenancy\Http\Middleware\SetCurrentCompany;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Support\Facades\Route;

/*
| P4 run 1 (tenancy.md v3.3, the P4 block): the content tables are not company-owned (writer_profiles
| U; stories and story_documents P), so no Content model uses BelongsToCompany. Only the producer's
| side (DiscoverController, StoryMaterials: X13) reads the current company; the writer's routes and
| the console never do. A story's status and its withdrawal are not mass-assignable. Discover is
| reached only inside the company group (SetCurrentCompany: membership, a suspended company refused).
|
| P4 run 2 (contract change, tenancy v3.4): the four deal tables are company-owned (scope C, below);
| the producer's deals controller and StoryMaterials' grant check read the current company; the
| writer's writes into a company go through WriterWrite (setter S10) and Prodmee's pause of offers
| through ModerateStories (S6, X14). The producer has ten routes now; the writer's offers, requests
| and badge routes stay outside the company group.
*/

test('no Content model is company-owned', function () {
    foreach ([WriterProfile::class, Story::class, StoryDocument::class] as $model) {
        expect(class_uses_recursive($model))->not->toHaveKey(BelongsToCompany::class);
    }
});

test('the deal tables are company-owned (scope C)', function () {
    foreach ([StoryAccessRequest::class, StoryInterest::class, Offer::class, OfferMessage::class] as $model) {
        expect(class_uses_recursive($model))->toHaveKey(BelongsToCompany::class);
    }
});

test('only the named Content files read the current company', function () {
    $readers = [];
    foreach (appSources() as $path => $source) {
        if (str_contains($path, '/Domain/Content/') && str_contains($source, 'CurrentCompany')) {
            $readers[] = substr($path, strpos($path, 'Domain/Content/') + 15);
        }
    }
    sort($readers);

    expect($readers)->toBe([
        'Actions/ModerateStories.php',
        'Actions/WriterWrite.php',
        'Http/Controllers/DiscoverController.php',
        'Http/Controllers/ProducerDealsController.php',
        // CH-012: the content gate reads the current company's value of `content.enabled` (it never
        // sets a company; the `company` middleware has run before it).
        'Http/Middleware/EnsureContentEnabled.php',
        'Services/StoryMaterials.php',
        // P4 run 3: Sícala's producer tools check the person is internal and not a partner, as the
        // producer routes do (ProducerDealsController::internal); they never set a company.
        'Sicala/ContentTools.php',
    ]);
});

test('a story\'s status, publication and withdrawal are not mass-assignable', function () {
    expect((new Story)->getFillable())->not->toContain('status', 'published_at', 'withdrawn_at', 'withdrawn_by', 'withdraw_reason')
        ->and((new WriterProfile)->getFillable())->toBe(['user_id', 'pen_name', 'representation', 'status']);
});

test('the producer routes sit in the company group; the writer routes and the console do not', function () {
    $company = [];
    $other = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        $middleware = $route->gatherMiddleware();
        $inCompany = in_array('company', $middleware, true) || in_array(SetCurrentCompany::class, $middleware, true);
        if (str_starts_with($uri, 'api/v1/content/')) {
            $company[$uri] = $inCompany;
        }
        if (preg_match('#^api/v1/(me/(stories|writer|offers|requests|content)|admin/stories)#', $uri) === 1) {
            $other[$uri] = $inCompany;
        }
    }

    expect(count($company))->toBe(10)
        ->and(array_unique(array_values($company)))->toBe([true])
        ->and(count($other))->toBeGreaterThan(10)
        ->and(array_unique(array_values($other)))->toBe([false]);
});
