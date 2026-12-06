<?php

use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryDocument;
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
*/

test('no Content model is company-owned', function () {
    foreach ([WriterProfile::class, Story::class, StoryDocument::class] as $model) {
        expect(class_uses_recursive($model))->not->toHaveKey(BelongsToCompany::class);
    }
});

test('only DiscoverController reads the current company in the Content domain (it hands the id to StoryMaterials, X13)', function () {
    $readers = [];
    foreach (appSources() as $path => $source) {
        if (str_contains($path, '/Domain/Content/') && str_contains($source, 'CurrentCompany')) {
            $readers[] = substr($path, strpos($path, 'Domain/Content/') + 15);
        }
    }
    sort($readers);

    expect($readers)->toBe(['Http/Controllers/DiscoverController.php']);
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
        if (str_starts_with($uri, 'api/v1/me/stories') || str_starts_with($uri, 'api/v1/me/writer') || str_starts_with($uri, 'api/v1/admin/stories')) {
            $other[$uri] = $inCompany;
        }
    }

    expect(count($company))->toBe(3)
        ->and(array_unique(array_values($company)))->toBe([true])
        ->and(count($other))->toBeGreaterThan(10)
        ->and(array_unique(array_values($other)))->toBe([false]);
});
